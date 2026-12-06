<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payout;
use App\Models\Reservation;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Orchestrates disbursing the restaurant's 60% share once an order is completed.
 * Idempotent (one payout per order) and never throws to the caller — a payout
 * problem must not block the reservation status update.
 */
class PayoutManager
{
    /** Start of the description of a payout whose result at Paymob is unknown. */
    public const UNCONFIRMED = 'UNCONFIRMED';

    public function __construct(private PaymobPayoutService $payouts)
    {
    }

    /**
     * Disburse the restaurant share for every paid order under a completed reservation.
     * @return array<int, Payout>
     */
    public function payoutForReservation(Reservation $reservation): array
    {
        $results = [];
        $orders = $reservation->orders()->where('payment_status', 'paid')->get();

        foreach ($orders as $order) {
            $results[] = $this->payoutForOrder($order, $reservation);
        }

        return array_filter($results);
    }

    /**
     * Disburse a single order's restaurant share. Returns the Payout record (or null on hard error).
     */
    public function payoutForOrder(Order $order, ?Reservation $reservation = null): ?Payout
    {
        // Idempotency: never pay the same order twice.
        $existing = Payout::where('order_id', $order->id)->first();
        if ($existing && in_array($existing->status, ['success', 'processing', 'pending'], true)) {
            return $existing;
        }

        $reservation = $reservation ?: $order->reservation;
        $restaurant = $reservation?->restaurant;
        $amount = (float) ($order->restaurant_share ?? 0);

        $payout = $existing ?: new Payout([
            'order_id' => $order->id,
            'reservation_id' => $reservation?->id,
            'restaurant_id' => $restaurant?->id,
            'amount' => $amount,
            'environment' => $this->payouts->environment(),
        ]);
        $payout->amount = $amount;
        $payout->environment = $this->payouts->environment();

        // Guard rails: skip (don't fail) when we shouldn't/can't disburse.
        if ($amount <= 0) {
            return $this->markSkipped($payout, 'Zero restaurant share.');
        }
        if ($amount < PaymobPayoutService::MIN_DISBURSE_AMOUNT) {
            return $this->markSkipped($payout, 'Restaurant share below Paymob minimum (' . PaymobPayoutService::MIN_DISBURSE_AMOUNT . ' EGP).');
        }
        if (!$this->payouts->isEnabled()) {
            return $this->markSkipped($payout, 'Payouts disabled (PAYOUT_ENABLED=false).');
        }
        if (!$restaurant || !$restaurant->hasPayoutAccount()) {
            return $this->markSkipped($payout, 'Restaurant has no complete payout account.');
        }

        try {
            $reference = PaymobPayoutService::referenceFor($order->id);
            $payout->client_reference_id = $reference;
            $payout->issuer = $restaurant->payout_issuer;
            $payout->status = 'processing';
            $payout->attempts = (int) $payout->attempts + 1;
            $payout->save();

            $payload = $this->payouts->buildPayload($restaurant, $amount, $reference);
            $response = $this->payouts->disburse($payload);

            $status = strtolower((string) ($response['disbursement_status'] ?? 'pending'));
            $payout->transaction_id = $response['transaction_id'] ?? null;
            $payout->status_code = $response['status_code'] ?? null;
            $payout->status_description = $response['status_description'] ?? null;
            $payout->response = $response;
            $payout->status = match ($status) {
                'success' => 'success',
                'failed' => 'failed',
                default => 'pending', // e.g. bank transfers settle later
            };
            if ($payout->status === 'success') {
                $payout->disbursed_at = now();
            }
            $payout->save();

            Log::channel('billing')->info('Payout processed', [
                'order_id' => $order->id,
                'status' => $payout->status,
                'transaction_id' => $payout->transaction_id,
                'amount' => $amount,
            ]);

            return $payout;
        } catch (Throwable $e) {
            $payout->status = 'failed';
            // Release B: when Paymob did not answer at all (a timeout), we cannot know whether the money
            // left. Such a payout is marked UNCONFIRMED and is never sent again automatically, so a
            // restaurant can never be paid twice. A person checks it in the Paymob dashboard.
            $unconfirmed = $e instanceof \Illuminate\Http\Client\ConnectionException;
            $payout->status_description = ($unconfirmed ? self::UNCONFIRMED . ': ' : '') . $e->getMessage();
            $payout->save();

            Log::channel('billing')->error('Payout failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return $payout;
        }
    }

    private function markSkipped(Payout $payout, string $reason): Payout
    {
        $payout->status = 'skipped';
        $payout->status_description = $reason;
        $payout->save();
        return $payout;
    }
}
