<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Payout;
use App\Models\PayoutBatch;
use App\Models\Setting;
use App\Services\PaymobPayoutService;
use App\Services\WeeklyPayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Release C: the admin Payouts page (L32). What Venyo owes each restaurant this week,
 * the total to move into the Payouts account before the send time, and past weeks.
 */
class PayoutAdminController extends BaseController
{
    public function __construct(private WeeklyPayoutService $weekly)
    {
    }

    public function index(): JsonResponse
    {
        $tz = WeeklyPayoutService::TZ;
        $now = now()->setTimezone($tz);

        // The week Boss is looking at: a closed batch that is not sent yet, or else the next cutoff.
        $open = PayoutBatch::whereIn('status', ['frozen', 'sending'])->orderBy('cutoff_at')->first();

        if ($open) {
            $lines = $open->payouts()->with('restaurant')->orderBy('id')->get()->map(fn(Payout $p) => $this->line($p));
            $current = [
                'kind' => 'closed',
                'batch_id' => $open->id,
                'cutoff_at' => $open->cutoff_at->setTimezone($tz)->toIso8601String(),
                'send_at' => $open->send_at->setTimezone($tz)->toIso8601String(),
                'paused' => (bool) $open->paused,
                'total' => (float) $open->total,
                'lines' => $lines,
            ];
            $held = $this->weekly->preview($this->weekly->nextCutoff($now))['held'];
        } else {
            $cutoff = $this->weekly->nextCutoff($now);
            $preview = $this->weekly->preview($cutoff);
            $current = [
                'kind' => 'preview',
                'batch_id' => null,
                'cutoff_at' => $cutoff->toIso8601String(),
                'send_at' => $this->weekly->sendTimeFor($cutoff)->toIso8601String(),
                'paused' => false,
                'total' => $preview['total'],
                'lines' => array_map(fn($l) => $l + ['status' => 'Not closed yet'], $preview['lines']),
            ];
            $held = $preview['held'];
        }

        // Balance of the Paymob Payouts account (only when payouts are switched on).
        $balance = null;
        $payouts = app(PaymobPayoutService::class);
        if ($payouts->isEnabled()) {
            try {
                $balance = $payouts->budgetInquire()['balance'];
            } catch (\Throwable $e) {
                $balance = null;
            }
        }

        // Release C2 (G95c): failed AND not-sent (skipped) lines both need Boss's attention.
        $failedLast = Payout::whereNotNull('payout_batch_id')->whereIn('status', ['failed', 'skipped'])
            ->where('created_at', '>=', now()->subDays(8))->count();

        $history = PayoutBatch::orderByDesc('cutoff_at')->limit(12)->get()->map(function (PayoutBatch $b) use ($tz) {
            $p = $b->payouts();
            return [
                'batch_id' => $b->id,
                'cutoff_at' => $b->cutoff_at->setTimezone($tz)->toIso8601String(),
                'status' => $b->status,
                'paused' => (bool) $b->paused,
                'restaurants' => (int) $b->restaurants_count,
                'total' => (float) $b->total,
                'sent_ok' => (clone $p)->whereIn('status', ['success', 'pending'])->count(),
                'failed' => (clone $p)->whereIn('status', ['failed', 'skipped'])->count(),
            ];
        });

        return $this->success([
            'settings' => $this->settingsData(),
            'current' => $current,
            'held' => $held,
            'payouts_enabled' => $payouts->isEnabled(),
            'payouts_balance' => $balance,
            'failed_last_week' => $failedLast,
            'history' => $history,
        ], 'Payouts retrieved');
    }

    public function batch(int $id): JsonResponse
    {
        $batch = PayoutBatch::findOrFail($id);
        $lines = $batch->payouts()->with(['restaurant', 'paidOrders.reservation', 'paidTableDeposits'])->orderBy('id')->get()
            ->map(fn(Payout $p) => $this->line($p) + [
                'orders_detail' => $p->paidOrders->map(fn($o) => [
                    'order_number' => $o->order_number,
                    'date' => optional($o->reservation?->reservation_date)->format('Y-m-d'),
                    'total' => (float) $o->total,
                    'paid_online' => (float) $o->online_amount,
                    'venyo' => (float) $o->venyo_commission,
                    'share' => (float) $o->restaurant_share,
                    'booking_status' => $o->reservation?->status,
                ])->values(),
                // Release E2: the table deposits this line pays (100% to the restaurant).
                'table_deposits_detail' => $p->paidTableDeposits->map(fn($r) => [
                    'reservation_id' => $r->id,
                    'date' => optional($r->reservation_date)->format('Y-m-d'),
                    'guests_count' => (int) $r->guests_count,
                    'table_deposit_amount' => (float) $r->table_deposit_amount,
                    'table_deposit_paid_at' => $r->table_deposit_paid_at?->toIso8601String(),
                    'booking_status' => $r->status,
                ])->values(),
            ]);

        return $this->success(['batch_id' => $batch->id, 'lines' => $lines], 'Batch retrieved');
    }

    public function pause(int $id): JsonResponse
    {
        $batch = PayoutBatch::findOrFail($id);
        if ($batch->status !== 'frozen') {
            return $this->error('This week is already being sent or was sent.', 422);
        }
        $batch->update(['paused' => true]);

        return $this->success(null, 'Paused. Nothing will be sent until you press Resume.');
    }

    public function resume(int $id): JsonResponse
    {
        $batch = PayoutBatch::findOrFail($id);
        if ($batch->status !== 'frozen') {
            return $this->error('This week is already being sent or was sent.', 422);
        }
        $batch->update(['paused' => false]);

        return $this->success(null, 'Resumed. The lines are sent at the send time, or within a minute if it has passed.');
    }

    public function settings(): JsonResponse
    {
        return $this->success($this->settingsData(), 'Payout settings');
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'weekday' => ['required', 'integer', 'min:0', 'max:6'],
            'cutoff_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'send_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ]);
        if ($v->fails()) {
            return $this->validationError($v->errors());
        }
        if ($request->input('send_time') < $request->input('cutoff_time')) {
            return $this->error('The send time must be after the cutoff time.', 422);
        }

        Setting::setValue(Setting::PAYOUT_WEEKDAY, (int) $request->input('weekday'));
        Setting::setValue(Setting::PAYOUT_CUTOFF_TIME, $request->input('cutoff_time'));
        Setting::setValue(Setting::PAYOUT_SEND_TIME, $request->input('send_time'));

        return $this->success($this->settingsData(), 'Payout settings saved');
    }

    private function settingsData(): array
    {
        return [
            'weekday' => Setting::payoutWeekday(),
            'cutoff_time' => Setting::payoutCutoffTime(),
            'send_time' => Setting::payoutSendTime(),
        ];
    }

    private function line(Payout $p): array
    {
        $orders = $p->paidOrders();

        return [
            'payout_id' => $p->id,
            'restaurant_id' => $p->restaurant_id,
            'restaurant' => $p->restaurant?->name_en ?? ('Restaurant #' . $p->restaurant_id),
            'account' => $this->weekly->maskedAccount($p->restaurant),
            'orders' => (int) $p->orders_count,
            'paid_online' => round((float) (clone $orders)->sum('online_amount'), 2),
            'venyo' => round((float) (clone $orders)->sum('venyo_commission'), 2),
            // Release E2: table deposits paid in this line (100% to the restaurant, no commission).
            'table_deposits' => (int) $p->paidTableDeposits()->count(),
            'table_deposit_paid' => round((float) $p->paidTableDeposits()->sum('table_deposit_amount'), 2),
            'due' => (float) $p->amount,
            'status' => match ($p->status) {
                'scheduled' => 'Ready',
                'processing', 'pending' => 'Sent, waiting for the bank',
                'success' => 'Received',
                'failed' => 'Failed: will retry',
                'skipped' => 'Not sent: ' . (string) $p->status_description,
                default => $p->status,
            },
        ];
    }
}
