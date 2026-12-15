<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Order;
use App\Models\Payout;
use App\Models\Reservation;
use App\Services\WeeklyPayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Release C: the restaurant's Payouts page (L31). The next Thursday payout, each booking in it,
 * the deposits still waiting, and past payouts. Paid every Thursday at 1:00 PM; the money reaches
 * the restaurant within 2 working days (by Monday, at the latest Tuesday).
 */
class PayoutController extends BaseController
{
    public function __construct(private WeeklyPayoutService $weekly)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $tz = WeeklyPayoutService::TZ;
        $now = now()->setTimezone($tz);

        // A line already closed and not yet received is "next"; otherwise the next cutoff's orders.
        $closed = Payout::where('restaurant_id', $restaurant->id)
            ->whereNotNull('payout_batch_id')
            ->whereIn('status', ['scheduled', 'processing'])
            ->with('batch')
            ->orderBy('id')
            ->first();

        if ($closed) {
            $sendAt = $closed->batch->send_at->copy()->setTimezone($tz);
            $orders = $closed->paidOrders()->with('reservation.user:id,name')->orderBy('id')->get();
            $total = (float) $closed->amount;
            // Release E2: table deposits in the closed line (100%, no commission).
            $tableDeposits = $closed->paidTableDeposits()->with('user:id,name')->orderBy('id')->get();
        } else {
            $cutoff = $this->weekly->nextCutoff($now);
            $sendAt = $this->weekly->sendTimeFor($cutoff);
            // Release C2 (G95b): orders with nothing for the restaurant (for example a VIP deposit equal to
            // Venyo's commission) are settled at the cutoff and are not listed.
            $orders = $this->weekly->eligibleOrders($cutoff, $restaurant->id)
                ->filter(fn(Order $o) => (float) $o->restaurant_share > 0)->values();
            // Release E2: paid table deposits due at the next cutoff (100%, no commission).
            $tableDeposits = $this->weekly->eligibleTableDeposits($cutoff, $restaurant->id);
            $tableDeposits->loadMissing('user:id,name');
            $total = round((float) $orders->sum('restaurant_share') + (float) $tableDeposits->sum('table_deposit_amount'), 2);
        }

        $waiting = $this->weekly->waitingOrders($restaurant->id, $this->weekly->nextCutoff($now))
            ->filter(fn(Order $o) => (float) $o->restaurant_share > 0)->values();

        $past = Payout::where('restaurant_id', $restaurant->id)
            ->whereNotNull('payout_batch_id')
            ->whereIn('status', ['success', 'pending', 'failed', 'skipped'])
            ->with('batch')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn(Payout $p) => [
                'date' => $p->batch?->send_at?->setTimezone($tz)->toIso8601String(),
                'amount' => (float) $p->amount,
                'orders' => (int) $p->orders_count,
                'reference' => $p->transaction_id,
                'status' => match ($p->status) {
                    'success' => 'Received',
                    'pending' => 'Sent, waiting for the bank',
                    'failed' => 'Being retried',
                    default => 'On hold',
                },
            ]);

        return $this->success([
            'next' => [
                'send_at' => $sendAt->toIso8601String(),
                // Release C2 (G95a): 2 and 3 working days after the send day (Egypt: Sunday to Thursday),
                // whatever payout day Boss chose. From a Thursday: Monday, at the latest Tuesday.
                'arrives_by' => WeeklyPayoutService::addWorkingDays($sendAt, 2)->toDateString(),
                'arrives_latest' => WeeklyPayoutService::addWorkingDays($sendAt, 3)->toDateString(),
                'total' => $total,
                'lines' => $orders->map(fn(Order $o) => $this->orderLine($o))->values(),
                // Release E2: table deposits paid in full (100% to the restaurant).
                'table_deposit_lines' => $tableDeposits->map(fn(Reservation $r) => $this->tableDepositLine($r))->values(),
                'table_deposits_total' => round((float) $tableDeposits->sum('table_deposit_amount'), 2),
            ],
            'waiting' => [
                'count' => $waiting->count(),
                'total' => round((float) $waiting->sum('restaurant_share'), 2),
            ],
            'payout_account_complete' => $restaurant->hasPayoutAccount(),
            'past' => $past,
        ], 'Payouts retrieved');
    }

    private function orderLine(Order $o): array
    {
        $r = $o->reservation;
        $name = trim((string) ($r?->user?->name ?? ''));

        return [
            'order_number' => $o->order_number,
            'date' => optional($r?->reservation_date)->format('Y-m-d'),
            'guest' => $name !== '' ? explode(' ', $name)[0] : 'Guest',
            'guests' => (int) ($r?->guests_count ?? 0),
            'total' => (float) $o->total,
            'paid_online' => (float) $o->online_amount,
            'venyo' => (float) $o->venyo_commission,
            'share' => (float) $o->restaurant_share,
        ];
    }


    /** Release E2: one paid table deposit in the next payout (100% to the restaurant). */
    private function tableDepositLine(Reservation $r): array
    {
        $name = trim((string) ($r->user?->name ?? ''));

        return [
            'reservation_id' => $r->id,
            'date' => optional($r->reservation_date)->format('Y-m-d'),
            'guest' => $name !== '' ? explode(' ', $name)[0] : 'Guest',
            'guests' => (int) $r->guests_count,
            'table_deposit_amount' => (float) $r->table_deposit_amount,
            'venyo' => 0.0,
            'share' => (float) $r->table_deposit_amount,
            'booking_status' => $r->status === 'no_show' ? 'No-show: deposit kept' : 'Completed',
        ];
    }
}
