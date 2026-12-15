<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payout;
use App\Models\PayoutBatch;
use App\Models\Reservation;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Release C: weekly payouts (Boss, 6 December, B181 and B182).
 *
 * Paymob does not let Venyo pay restaurants from the Pay-in account. Boss moves the money by
 * hand to the Payouts account once a week, so restaurants are paid once a week:
 *
 *  - CUTOFF, Thursday 12:00 PM (Cairo): the week is closed. A paid pre-order goes into the
 *    payout when its booking time has passed and the booking is Completed or No-show.
 *    Later bookings wait for a later Thursday (so a refund can still come out of them).
 *  - Boss sees the exact total on the admin Payouts page and tops up the Payouts account.
 *  - SEND, Thursday 1:00 PM: every restaurant's line is sent automatically. A failed line is
 *    retried by payouts:retry and reported by e-mail, as before.
 *
 * Old one-order payouts created before Release C are left to payouts:retry, never repaid here.
 */
class WeeklyPayoutService
{
    public const TZ = 'Africa/Cairo';

    /** Booking statuses whose deposit is paid to the restaurant. */
    public const PAYABLE_STATUSES = ['completed', 'no_show'];

    public function __construct(private PayoutManager $manager)
    {
    }

    /** The most recent cutoff at or before $now. */
    public function lastCutoff(?Carbon $now = null): Carbon
    {
        $now = ($now ?: now())->copy()->setTimezone(self::TZ);
        [$h, $m] = array_map('intval', explode(':', Setting::payoutCutoffTime()));
        $c = $now->copy()->setTime($h, $m, 0);
        while ($c->dayOfWeek !== Setting::payoutWeekday() || $c->greaterThan($now)) {
            $c->subDay();
        }

        return $c;
    }

    /** The next cutoff strictly after $now. */
    public function nextCutoff(?Carbon $now = null): Carbon
    {
        return $this->lastCutoff($now)->addWeek();
    }

    /** The send moment that belongs to a cutoff (same day, send time). */
    public function sendTimeFor(Carbon $cutoff): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', Setting::payoutSendTime()));
        $send = $cutoff->copy()->setTimezone(self::TZ)->setTime($h, $m, 0);

        return $send->lessThan($cutoff) ? $cutoff->copy() : $send;
    }

    /**
     * Paid pre-orders not yet in any weekly payout, whose booking time is before $cutoff and whose
     * booking is Completed or No-show. Orders that already have an old one-order payout are left out.
     */
    public function eligibleOrders(Carbon $cutoff, ?int $restaurantId = null): Collection
    {
        $cutoffLocal = $cutoff->copy()->setTimezone(self::TZ);

        $orders = Order::query()
            ->with(['reservation:id,restaurant_id,user_id,reservation_date,reservation_time,status,guests_count', 'reservation.user:id,name'])
            ->where('payment_status', 'paid')
            ->whereNull('payout_id')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('payouts')->whereColumn('payouts.order_id', 'orders.id');
            })
            ->whereHas('reservation', function ($q) use ($cutoffLocal, $restaurantId) {
                $q->whereIn('status', self::PAYABLE_STATUSES)
                    ->whereDate('reservation_date', '<=', $cutoffLocal->toDateString());
                if ($restaurantId) {
                    $q->where('restaurant_id', $restaurantId);
                }
            })
            ->orderBy('id')
            ->get();

        // The booking time itself must be before the cutoff (the date filter above is only a first cut).
        return $orders->filter(fn(Order $o) => $this->bookingMoment($o)?->lessThan($cutoffLocal))->values();
    }

    /**
     * Release E2: paid table deposits not yet in any weekly payout, whose booking time is before
     * $cutoff and whose booking is Completed or No-show. The full amount goes to the restaurant
     * (100%, 0% Venyo commission).
     */
    public function eligibleTableDeposits(Carbon $cutoff, ?int $restaurantId = null): Collection
    {
        $cutoffLocal = $cutoff->copy()->setTimezone(self::TZ);

        $query = Reservation::query()
            ->where('table_deposit_status', 'paid')
            ->whereNull('table_deposit_payout_id')
            ->where('table_deposit_amount', '>', 0)
            ->whereIn('status', self::PAYABLE_STATUSES)
            ->whereDate('reservation_date', '<=', $cutoffLocal->toDateString());
        if ($restaurantId) {
            $query->where('restaurant_id', $restaurantId);
        }

        $reservations = $query->orderBy('id')->get();

        // The booking time itself must be before the cutoff (the date filter above is only a first cut).
        return $reservations->filter(function (Reservation $r) use ($cutoffLocal) {
            $moment = $this->reservationBookingMoment($r);

            return $moment && $moment->lessThan($cutoffLocal);
        })->values();
    }

    /** Paid pre-orders of one restaurant that are not payable yet (booking still ahead, or not closed). */
    public function waitingOrders(int $restaurantId, Carbon $cutoff): Collection
    {
        $eligibleIds = $this->eligibleOrders($cutoff, $restaurantId)->pluck('id')->all();

        return Order::query()
            ->with('reservation:id,restaurant_id,user_id,reservation_date,reservation_time,status,guests_count', 'reservation.user:id,name')
            ->where('payment_status', 'paid')
            ->whereNull('payout_id')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('payouts')->whereColumn('payouts.order_id', 'orders.id');
            })
            ->whereHas('reservation', fn($q) => $q->where('restaurant_id', $restaurantId)->whereNotIn('status', ['canceled', 'rejected']))
            ->whereNotIn('id', $eligibleIds)
            ->orderBy('id')
            ->get();
    }

    /**
     * Release C2 (G95a): the date N working days after $from. Working days in Egypt: Sunday to Thursday
     * (Friday and Saturday are the weekend). From a Thursday: 2 = Monday, 3 = Tuesday.
     */
    public static function addWorkingDays(Carbon $from, int $days): Carbon
    {
        $d = $from->copy()->startOfDay();
        while ($days > 0) {
            $d->addDay();
            if (!in_array($d->dayOfWeek, [Carbon::FRIDAY, Carbon::SATURDAY], true)) {
                $days--;
            }
        }

        return $d;
    }

    public function bookingMoment(Order $order): ?Carbon
    {
        return $order->reservation ? $this->reservationBookingMoment($order->reservation) : null;
    }

    /** The booking date & time of a reservation in Cairo wall clock (null = no booking date). */
    public function reservationBookingMoment(Reservation $r): ?Carbon
    {
        if (!$r->reservation_date) {
            return null;
        }
        $date = Carbon::parse($r->reservation_date)->format('Y-m-d');
        $time = $r->reservation_time ? substr((string) $r->reservation_time, 0, 8) : '00:00:00';

        return Carbon::parse("$date $time", self::TZ);
    }

    /**
     * Lines a cutoff would produce now, without saving anything (the admin page shows this
     * before 12:00 PM). Restaurants without a complete payout account are "held".
     */
    public function preview(Carbon $cutoff): array
    {
        $lines = [];
        $held = [];

        $payable = $this->eligibleOrders($cutoff)->filter(fn(Order $o) => (float) $o->restaurant_share > 0);
        $ordersByRestaurant = $payable->groupBy(fn(Order $o) => $o->reservation->restaurant_id);

        // Release E2: paid table deposits (100% to the restaurant, 0% commission) join the same line.
        $depositsByRestaurant = $this->eligibleTableDeposits($cutoff)->groupBy('restaurant_id');

        $restaurantIds = $ordersByRestaurant->keys()->merge($depositsByRestaurant->keys())->unique();
        foreach ($restaurantIds as $restaurantId) {
            $orders = $ordersByRestaurant->get($restaurantId, collect());
            $deposits = $depositsByRestaurant->get($restaurantId, collect());
            $restaurant = \App\Models\Restaurant::find($restaurantId);
            $line = [
                'restaurant_id' => (int) $restaurantId,
                'restaurant' => $restaurant?->name_en ?? ('Restaurant #' . $restaurantId),
                'account' => $this->maskedAccount($restaurant),
                'orders' => $orders->count(),
                'paid_online' => round((float) $orders->sum('online_amount'), 2),
                'venyo' => round((float) $orders->sum('venyo_commission'), 2),
                // Release E2: table deposits paid in full, no commission.
                'table_deposits' => $deposits->count(),
                'table_deposit_paid' => round((float) $deposits->sum('table_deposit_amount'), 2),
                'due' => round((float) $orders->sum('restaurant_share') + (float) $deposits->sum('table_deposit_amount'), 2),
            ];
            if (!$restaurant || !$restaurant->hasPayoutAccount()) {
                $line['reason'] = 'No complete payout account';
                $held[] = $line;
            } elseif ($line['due'] < PaymobPayoutService::MIN_DISBURSE_AMOUNT) {
                $line['reason'] = 'Below ' . PaymobPayoutService::MIN_DISBURSE_AMOUNT . ' EGP: carried to next week';
                $held[] = $line;
            } else {
                $lines[] = $line;
            }
        }

        return [
            'lines' => $lines,
            'held' => $held,
            'total' => round(array_sum(array_column($lines, 'due')), 2),
        ];
    }

    /**
     * Close the week at $cutoff: one "scheduled" payout line per restaurant, orders linked to it.
     * Safe to call twice: the batch for a cutoff is created only once.
     */
    public function freeze(Carbon $cutoff): ?PayoutBatch
    {
        $cutoff = $cutoff->copy()->setTimezone(self::TZ);

        $batch = DB::transaction(function () use ($cutoff) {
            if (PayoutBatch::where('cutoff_at', $cutoff->format('Y-m-d H:i:s'))->lockForUpdate()->exists()) {
                return null;
            }

            $batch = PayoutBatch::create([
                'cutoff_at' => $cutoff->format('Y-m-d H:i:s'),
                'send_at' => $this->sendTimeFor($cutoff)->format('Y-m-d H:i:s'),
                'status' => 'frozen',
            ]);

            // Orders with nothing for the restaurant (e.g. a VIP deposit equal to Venyo's commission, or the
            // free pre-order period) are marked settled with payout_id = 0, so they never wait for ever.
            $zero = $this->eligibleOrders($cutoff)->filter(fn(Order $o) => (float) $o->restaurant_share <= 0)->pluck('id');
            if ($zero->isNotEmpty()) {
                Order::whereIn('id', $zero)->whereNull('payout_id')->update(['payout_id' => 0]);
            }

            $preview = $this->preview($cutoff);
            foreach ($preview['lines'] as $line) {
                $orders = $this->eligibleOrders($cutoff, $line['restaurant_id']);
                $ids = Order::whereIn('id', $orders->pluck('id'))->whereNull('payout_id')
                    ->where('restaurant_share', '>', 0)->lockForUpdate()->pluck('id');

                // Release E2: paid table deposits due this week join the same line (100%, no commission).
                $depositIds = Reservation::whereIn('id', $this->eligibleTableDeposits($cutoff, $line['restaurant_id'])->pluck('id'))
                    ->whereNull('table_deposit_payout_id')->lockForUpdate()->pluck('id');

                if ($ids->isEmpty() && $depositIds->isEmpty()) {
                    continue;
                }
                $amount = round((float) Order::whereIn('id', $ids)->sum('restaurant_share')
                    + (float) Reservation::whereIn('id', $depositIds)->sum('table_deposit_amount'), 2);

                $payout = Payout::create([
                    'payout_batch_id' => $batch->id,
                    'order_id' => null,
                    'reservation_id' => null,
                    'restaurant_id' => $line['restaurant_id'],
                    'amount' => $amount,
                    'orders_count' => $ids->count(),
                    'environment' => app(PaymobPayoutService::class)->environment(),
                    'status' => 'scheduled',
                    'attempts' => 0,
                ]);
                Order::whereIn('id', $ids)->update(['payout_id' => $payout->id]);
                // Release E2: mark the table deposits this line pays.
                Reservation::whereIn('id', $depositIds)->update(['table_deposit_payout_id' => $payout->id]);
            }

            $batch->total = round((float) $batch->payouts()->sum('amount'), 2);
            $batch->restaurants_count = $batch->payouts()->count();
            $batch->save();

            return $batch;
        });

        if ($batch) {
            Log::channel('billing')->info('Weekly payout batch frozen', ['batch_id' => $batch->id, 'total' => $batch->total]);
            if ($batch->restaurants_count > 0) {
                $this->sendTopUpAlert($batch);
            }
        }

        return $batch;
    }

    /** Send every scheduled line of a batch (at the send time). Paused batches wait. */
    public function send(PayoutBatch $batch): PayoutBatch
    {
        $claimed = PayoutBatch::where('id', $batch->id)
            ->where('status', 'frozen')
            ->where('paused', false)
            ->update(['status' => 'sending']);
        if (!$claimed) {
            return $batch->fresh();
        }

        foreach ($batch->payouts()->where('status', 'scheduled')->orderBy('id')->get() as $payout) {
            try {
                $this->manager->sendBatchPayout($payout);
            } catch (\Throwable $e) {
                Log::channel('billing')->error('Weekly payout send error', ['payout_id' => $payout->id, 'error' => $e->getMessage()]);
            }
        }

        $batch->refresh();
        $batch->status = 'sent';
        $batch->sent_at = now();
        $batch->save();

        return $batch;
    }

    /** One e-mail to Boss at the cutoff: how much to move into the Payouts account before the send time. */
    protected function sendTopUpAlert(PayoutBatch $batch): void
    {
        $lines = $batch->payouts()->with('restaurant:id,name_en')->get()
            ->map(function (Payout $p) {
                $parts = [];
                if ($p->orders_count > 0) {
                    $parts[] = $p->orders_count . ' orders';
                }
                // Release E2: table deposits paid in this line (100%, no commission).
                $deposits = $p->paidTableDeposits()->count();
                if ($deposits > 0) {
                    $parts[] = $deposits . ' table deposits';
                }

                return '- ' . ($p->restaurant->name_en ?? ('Restaurant #' . $p->restaurant_id)) . ': ' . number_format((float) $p->amount, 2) . ' EGP (' . ($parts ? implode(', ', $parts) : 'nothing') . ')';
            })
            ->implode("\n");

        AdminAlert::send(
            'Weekly payouts: move ' . number_format((float) $batch->total, 2) . ' EGP to the Payouts account before ' . $batch->send_at->setTimezone(self::TZ)->format('g:i A'),
            "This week's restaurant payouts are ready (cutoff " . $batch->cutoff_at->setTimezone(self::TZ)->format('l j M, g:i A') . ").\n\n"
            . ($lines ?: '(nothing to pay this week)') . "\n\n"
            . 'Total: ' . number_format((float) $batch->total, 2) . " EGP.\n\n"
            . 'Please move this amount from the Paymob Pay-in account to the Payouts account. At '
            . $batch->send_at->setTimezone(self::TZ)->format('g:i A')
            . ' the website sends every line by itself. To stop it this week, press "Pause this week" on the admin Payouts page.'
        );
    }

    public function maskedAccount($restaurant): string
    {
        if (!$restaurant || !$restaurant->hasPayoutAccount()) {
            return 'No payout account';
        }
        $number = (string) ($restaurant->payout_bank_account_number ?: $restaurant->payout_msisdn);

        return ucfirst(str_replace('_', ' ', (string) $restaurant->payout_issuer)) . ' •••• ' . substr($number, -4);
    }
}
