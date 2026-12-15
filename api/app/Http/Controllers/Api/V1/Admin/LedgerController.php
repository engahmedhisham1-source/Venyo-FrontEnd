<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Order;
use App\Models\Payout;
use App\Models\Reservation;
use App\Models\Setting;
use App\Services\WeeklyPayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Release C5: the ledger (B38, H1).
 *
 * One line for every pre-order deposit Venyo received, with how it was split and where the restaurant's
 * share is now, and a summary of what Venyo owes each restaurant today. It guides Boss's manual transfer
 * from the Paymob Pay-in account to the Payouts account (B182).
 *
 * Where a restaurant's share is ("transfer"):
 *   owed       the booking date & time (Africa/Cairo) has passed, it is Completed or No-show, and the
 *              share waits for the next payout day
 *   scheduled  in the closed list of the coming payout day
 *   failed     the payout failed or was not sent (Venyo still owes it)
 *   coming     the booking has not happened yet (owed once it is Completed or a No-show)
 *   on_hold    the booking was cancelled or rejected after the deposit was paid (open question E84)
 *   sent       sent to the restaurant
 *   nothing    nothing for the restaurant (for example a VIP deposit equal to Venyo's commission)
 *
 * "Venyo owes today" = owed + scheduled + failed.
 * Not in this release: the Paymob fee per payment (not saved today) and the staff share (E28, not decided).
 */
class LedgerController extends BaseController
{
    private const MAX_ROWS = 5000;

    public const TRANSFER_NAMES = [
        'owed'      => 'Owed: waiting for the payout day',
        'scheduled' => "In this payout day's list",
        'failed'    => 'Failed or not sent: still owed',
        'coming'    => 'Booking not happened yet',
        'on_hold'   => 'On hold: booking cancelled',
        'sent'      => 'Sent',
        'nothing'   => 'Nothing to pay',
    ];

    private const OWED_NOW = ['owed', 'scheduled', 'failed'];

    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'restaurant_id' => 'nullable|integer',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'transfer' => 'nullable|in:' . implode(',', array_keys(self::TRANSFER_NAMES)),
            'search' => 'nullable|string|max:60',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $tz = WeeklyPayoutService::TZ;
        $query = Order::query()
            ->where('payment_status', 'paid')
            ->with(['reservation.restaurant:id,name_en', 'reservation.user:id,name,email', 'weeklyPayout.batch', 'legacyPayout'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id');

        if ($request->filled('restaurant_id')) {
            $rid = (int) $request->input('restaurant_id');
            $query->whereHas('reservation', fn($q) => $q->where('restaurant_id', $rid));
        }
        if ($request->filled('from')) {
            $query->where('paid_at', '>=', \Carbon\Carbon::parse($request->input('from'), $tz)->startOfDay());
        }
        if ($request->filled('to')) {
            $query->where('paid_at', '<=', \Carbon\Carbon::parse($request->input('to'), $tz)->endOfDay());
        }
        if ($request->filled('search')) {
            $term = '%' . str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->input('search'))) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('order_number', 'like', $term)
                    ->orWhereHas('reservation.user', fn($u) => $u->where(fn($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term)));
            });
        }

        $orders = $query->limit(self::MAX_ROWS + 1)->get();
        $truncated = $orders->count() > self::MAX_ROWS;
        $orders = $orders->take(self::MAX_ROWS);

        $rows = $orders->map(fn(Order $o) => $this->row($o, $tz));
        if ($request->filled('transfer')) {
            $wanted = (string) $request->input('transfer');
            $rows = $rows->filter(fn($r) => $r['transfer'] === $wanted)->values();
        }

        // Release E2: paid table deposits owed now (100% to the restaurant, no commission).
        $tableDeposits = $this->tableDepositRows($tz);

        return $this->success([
            'rows' => $rows->values(),
            'table_deposits' => $tableDeposits,
            'totals' => $this->totals($rows),
            'truncated' => $truncated,
            'transfer_names' => self::TRANSFER_NAMES,
        ], 'Ledger retrieved');
    }

    /** "Today Venyo owes Restaurant A: EGP 3,850": one line per restaurant, over every paid deposit. */
    public function summary(): JsonResponse
    {
        $tz = WeeklyPayoutService::TZ;
        $per = [];

        Order::query()
            ->where('payment_status', 'paid')
            ->with(['reservation.restaurant:id,name_en', 'weeklyPayout', 'legacyPayout'])
            ->orderBy('id')
            ->chunk(500, function ($orders) use (&$per, $tz) {
                foreach ($orders as $o) {
                    $r = $this->row($o, $tz);
                    $key = $r['restaurant_id'] ?? 0;
                    if (!isset($per[$key])) {
                        $per[$key] = [
                            'restaurant_id' => $r['restaurant_id'],
                            'restaurant' => $r['restaurant'],
                            'owed_now' => 0.0, 'coming' => 0.0, 'on_hold' => 0.0, 'sent' => 0.0, 'deposits' => 0,
                        ];
                    }
                    $per[$key]['deposits']++;
                    $share = $r['restaurant_share'];
                    // Release E2: table deposits on the same reservation add their full amount.
                    $share += (float) ($r['table_deposit_amount'] ?? 0);
                    if (in_array($r['transfer'], self::OWED_NOW, true)) {
                        $per[$key]['owed_now'] += $share;
                    } elseif ($r['transfer'] === 'coming') {
                        $per[$key]['coming'] += $share;
                    } elseif ($r['transfer'] === 'on_hold') {
                        $per[$key]['on_hold'] += $share;
                    } elseif ($r['transfer'] === 'sent') {
                        $per[$key]['sent'] += $share;
                    }
                }
            });

        $list = collect($per)->map(function ($x) {
            foreach (['owed_now', 'coming', 'on_hold', 'sent'] as $k) {
                $x[$k] = round($x[$k], 2);
            }
            return $x;
        })->sortByDesc('owed_now')->values();

        return $this->success([
            'as_of' => now()->setTimezone($tz)->toIso8601String(),
            'restaurants' => $list,
            'owed_now' => round((float) $list->sum('owed_now'), 2),
            'coming' => round((float) $list->sum('coming'), 2),
            'on_hold' => round((float) $list->sum('on_hold'), 2),
            'sent' => round((float) $list->sum('sent'), 2),
        ], 'Ledger summary retrieved');
    }

    /** Boss's note on one ledger line (the order). */
    public function updateNote(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), ['note' => 'nullable|string|max:500']);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }
        $order = Order::where('payment_status', 'paid')->findOrFail($id);
        $order->update(['admin_note' => trim((string) $request->input('note', '')) ?: null]);

        return $this->success(['id' => $order->id, 'note' => $order->admin_note], 'Note saved');
    }

    private function row(Order $o, string $tz): array
    {
        $res = $o->reservation;
        [$transfer, $payout] = $this->transferOf($o);
        $total = (float) $o->total;
        $online = (float) $o->online_amount;

        return [
            'id' => $o->id,
            'order_number' => $o->order_number,
            'reservation_id' => $res?->id,
            'booking_date' => $res?->reservation_date ? $res->reservation_date->format('Y-m-d') . ' ' . substr((string) $res->reservation_time, 0, 5) : null,
            'booking_status' => $res?->status,
            'restaurant_id' => $res?->restaurant_id,
            'restaurant' => $res?->restaurant?->name_en ?? ($res ? 'Restaurant #' . $res->restaurant_id : '-'),
            'booker' => $res?->user?->name ?? '-',
            'booker_email' => $res?->user?->email,
            'paid_at' => $o->paid_at?->setTimezone($tz)->toIso8601String(),
            'total' => round($total, 2),
            'deposit' => round($online, 2),
            'deposit_percent' => $total > 0 ? round($online / $total * 100, 2) : null,
            'deposit_status' => $o->deposit_status ? (Setting::STATUS_NAMES[$o->deposit_status] ?? $o->deposit_status) : null,
            'venyo_commission' => round((float) $o->venyo_commission, 2),
            // Release D2b (D1 test W2): Venyo Rewards Venyo paid on this deposit (points + voucher)
            'rewards' => round((float) ($o->points_discount ?? 0) + (float) ($o->voucher_discount ?? 0), 2),
            'restaurant_share' => round((float) $o->restaurant_share, 2),
            'pay_at_restaurant' => round((float) $o->remaining_amount, 2),
            // Release E2: the table deposit paid on this booking (100% to the restaurant, no commission).
            'table_deposit_amount' => (float) ($res?->table_deposit_amount ?? 0),
            'table_deposit_status' => $res?->table_deposit_status,
            'table_deposit_paid_at' => $res?->table_deposit_paid_at?->setTimezone($tz)->toIso8601String(),
            'payment_status' => $o->payment_status,
            'transfer' => $transfer,
            'transfer_name' => self::TRANSFER_NAMES[$transfer],
            'transfer_detail' => $payout ? trim(($payout->status_description ?? '')) : null,
            'payout_id' => $payout?->id,
            'transfer_date' => $this->transferDate($payout, $transfer, $tz),
            'note' => $o->admin_note,
        ];
    }

    /** Sent: when it was sent. In the closed list: when it will be sent. */
    private function transferDate(?Payout $payout, string $transfer, string $tz): ?string
    {
        if (!$payout) {
            return null;
        }
        $at = $payout->disbursed_at ?? ($transfer === 'scheduled' ? $payout->batch?->send_at : null);

        return $at ? \Carbon\Carbon::parse($at)->setTimezone($tz)->toIso8601String() : null;
    }

    /** @return array{0: string, 1: ?Payout} */
    private function transferOf(Order $o): array
    {
        if ($o->payout_id !== null && (int) $o->payout_id === 0) {
            return ['nothing', null];
        }
        if ((float) $o->restaurant_share <= 0) {
            return ['nothing', null];
        }

        $payout = $o->payout_id ? $o->weeklyPayout : $o->legacyPayout;
        if ($payout) {
            return [match ($payout->status) {
                'scheduled' => 'scheduled',
                'success', 'pending', 'processing' => 'sent',
                default => 'failed', // failed, skipped
            }, $payout];
        }

        $status = $o->reservation?->status;
        if (in_array($status, WeeklyPayoutService::PAYABLE_STATUSES, true)) {
            // Release D5 (G101a): wait until the booking date and time in Cairo has passed,
            // the same rule the weekly payout uses before it pays a Completed / No-show booking.
            $bookingMoment = app(WeeklyPayoutService::class)->bookingMoment($o);
            if ($bookingMoment && $bookingMoment->greaterThan(\Carbon\Carbon::now(WeeklyPayoutService::TZ))) {
                return ['coming', null];
            }
            return ['owed', null];
        }
        if (in_array($status, ['canceled', 'cancelled', 'rejected'], true)) {
            return ['on_hold', null];
        }

        return ['coming', null];
    }

    private function totals($rows): array
    {
        $sum = fn($key) => round((float) $rows->sum($key), 2);
        $owed = round((float) $rows->filter(fn($r) => in_array($r['transfer'], self::OWED_NOW, true))->sum('restaurant_share'), 2);

        return [
            'deposits' => $rows->count(),
            'total' => $sum('total'),
            'deposit' => $sum('deposit'),
            'venyo_commission' => $sum('venyo_commission'),
            'rewards' => $sum('rewards'),
            'restaurant_share' => $sum('restaurant_share'),
            'owed_now' => $owed,
        ];
    }

    /**
     * Release E2: paid table deposits (100% to the restaurant, 0% commission).
     * One row per reservation with a paid table deposit, with the same transfer state
     * as the ledger columns (owed / scheduled / failed / coming / on_hold / sent).
     */
    private function tableDepositRows(string $tz): array
    {
        $weekly = app(WeeklyPayoutService::class);

        $reservations = Reservation::query()
            ->where('table_deposit_status', 'paid')
            ->where('table_deposit_amount', '>', 0)
            ->with(['restaurant:id,name_en', 'user:id,name,email', 'tableDepositPayout.batch'])
            ->orderByDesc('table_deposit_paid_at')
            ->limit(self::MAX_ROWS)
            ->get();

        return $reservations->map(function (Reservation $r) use ($tz, $weekly) {
            $payout = $r->tableDepositPayout;
            if ($payout) {
                $transfer = match ($payout->status) {
                    'scheduled' => 'scheduled',
                    'success', 'pending', 'processing' => 'sent',
                    default => 'failed',
                };
            } elseif (in_array($r->status, WeeklyPayoutService::PAYABLE_STATUSES, true)) {
                $moment = $weekly->reservationBookingMoment($r);
                $transfer = ($moment && $moment->greaterThan(\Carbon\Carbon::now(WeeklyPayoutService::TZ)))
                    ? 'coming'
                    : 'owed';
            } elseif (in_array($r->status, ['canceled', 'cancelled', 'rejected'], true)) {
                $transfer = 'on_hold';
            } else {
                $transfer = 'coming';
            }

            return [
                'reservation_id' => $r->id,
                'restaurant_id' => $r->restaurant_id,
                'restaurant' => $r->restaurant?->name_en ?? ('Restaurant #' . $r->restaurant_id),
                'booker' => $r->user?->name ?? '-',
                'booker_email' => $r->user?->email,
                'booking_date' => $r->reservation_date ? $r->reservation_date->format('Y-m-d') . ' ' . substr((string) $r->reservation_time, 0, 5) : null,
                'booking_status' => $r->status,
                'guests_count' => (int) $r->guests_count,
                'table_deposit_amount' => round((float) $r->table_deposit_amount, 2),
                'table_deposit_status' => $r->table_deposit_status,
                'table_deposit_paid_at' => $r->table_deposit_paid_at?->setTimezone($tz)->toIso8601String(),
                'venyo_commission' => 0.0,
                'restaurant_share' => round((float) $r->table_deposit_amount, 2),
                'transfer' => $transfer,
                'transfer_name' => self::TRANSFER_NAMES[$transfer],
                'payout_id' => $payout?->id,
            ];
        })->values()->all();
    }
}
