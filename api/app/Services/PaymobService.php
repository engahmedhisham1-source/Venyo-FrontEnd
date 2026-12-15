<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\PaymentTransaction;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class PaymobService
{
    private string $apiKey;
    private string $integrationId;
    private string $iframeId;
    private string $hmacSecret;
    private string $baseUrl;
    private ?string $authToken = null;

    public function __construct()
    {
        $this->apiKey = config('paymob.api_key');
        $this->integrationId = config('paymob.integration_id');
        $this->iframeId = config('paymob.iframe_id');
        $this->hmacSecret = config('paymob.hmac_secret');
        $this->baseUrl = config('paymob.base_url');
    }

    /**
     * Step 1: Authenticate with Paymob and get an auth token.
     * 
     * @throws Exception
     */
    public function authenticate(): string
    {
        if ($this->authToken) {
            return $this->authToken;
        }

        $response = Http::timeout(30)->post("{$this->baseUrl}/auth/tokens", [
            'api_key' => $this->apiKey,
        ]);

        if (!$response->successful()) {
            Log::channel('billing')->error('Paymob Auth Failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new Exception('Failed to authenticate with Paymob');
        }

        $this->authToken = $response->json('token');
        return $this->authToken;
    }

    /**
     * Step 2: Register an order with Paymob.
     * 
     * @param Invoice $invoice
     * @return array Order response from Paymob
     * @throws Exception
     */
    public function createOrder(Invoice $invoice): array
    {
        $token = $this->authenticate();

        // Amount in cents (Paymob requires amount * 100)
        $amountCents = (int) round($invoice->amount * 100);

        // Use unique merchant_order_id per attempt to avoid "duplicate" errors on retry
        // Format: INV-XXXXX-TIMESTAMP
        $merchantOrderId = $invoice->invoice_number . '-' . time();

        $response = Http::timeout(30)->post("{$this->baseUrl}/ecommerce/orders", [
            'auth_token' => $token,
            'delivery_needed' => false,
            'amount_cents' => $amountCents,
            'currency' => 'EGP',
            'merchant_order_id' => $merchantOrderId,
            'items' => [
                [
                    'name' => $invoice->credits
                        ? 'Venyo Campaign Credits - ' . (int) $invoice->credits
                        : ($invoice->restaurant_promotion_id
                            ? 'Venyo Featured'
                            : 'Venyo Subscription - ' . ($invoice->subscription?->plan?->name_en ?? 'Plan')),
                    'amount_cents' => $amountCents,
                    'quantity' => 1,
                ],
            ],
        ]);

        if (!$response->successful()) {
            Log::channel('billing')->error('Paymob Order Creation Failed', [
                'invoice_id' => $invoice->id,
                'merchant_order_id' => $merchantOrderId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new Exception('Failed to create Paymob order');
        }

        Log::channel('billing')->info('Paymob Order Created', [
            'invoice_id' => $invoice->id,
            'merchant_order_id' => $merchantOrderId,
            'paymob_order_id' => $response->json('id'),
            'amount_cents' => $amountCents,
        ]);

        return $response->json();
    }

    /**
     * Step 3: Generate a payment key for the iFrame.
     * 
     * @param Invoice $invoice
     * @param int $paymobOrderId
     * @return string Payment key token
     * @throws Exception
     */
    public function getPaymentKey(Invoice $invoice, int $paymobOrderId): string
    {
        $token = $this->authenticate();
        $restaurant = $invoice->restaurant;
        $owner = $restaurant?->owner;

        // Amount in cents
        $amountCents = (int) round($invoice->amount * 100);

        // Build billing data (required by Paymob)
        $billingData = [
            'first_name' => $owner?->name ?? 'Restaurant',
            'last_name' => 'Owner',
            'email' => $owner?->email ?? 'no-email@venyo.com',
            'phone_number' => $this->formatPhoneNumber($restaurant?->phone ?? '+201000000000'),
            'apartment' => 'N/A',
            'floor' => 'N/A',
            'street' => $restaurant?->address ?? 'N/A',
            'building' => 'N/A',
            'shipping_method' => 'N/A',
            'postal_code' => 'N/A',
            'city' => $restaurant?->subArea?->name_en ?? 'Cairo',
            'state' => $restaurant?->subArea?->area?->name_en ?? 'Cairo',
            'country' => 'EG',
        ];

        $response = Http::timeout(30)->post("{$this->baseUrl}/acceptance/payment_keys", [
            'auth_token' => $token,
            'amount_cents' => $amountCents,
            'expiration' => config('paymob.payment_key_expiration', 3600),
            'order_id' => $paymobOrderId,
            'billing_data' => $billingData,
            'currency' => 'EGP',
            'integration_id' => (int) $this->integrationId,
            'lock_order_when_paid' => true,
        ]);

        if (!$response->successful()) {
            Log::channel('billing')->error('Paymob Payment Key Failed', [
                'invoice_id' => $invoice->id,
                'order_id' => $paymobOrderId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new Exception('Failed to generate payment key');
        }

        return $response->json('token');
    }

    /**
     * Get the iFrame URL for embedding the payment form.
     * 
     * @param string $paymentKey
     * @return string Full iFrame URL
     */
    public function getIframeUrl(string $paymentKey): string
    {
        return "https://accept.paymob.com/api/acceptance/iframes/{$this->iframeId}?payment_token={$paymentKey}";
    }

    /**
     * Verify HMAC signature from Paymob webhook.
     * CRITICAL: This prevents payment spoofing attacks.
     * 
     * @param array $data Transaction data from webhook
     * @param string $receivedHmac HMAC received in request
     * @return bool Whether the HMAC is valid
     */
    public function verifyHmac(array $data, string $receivedHmac): bool
    {
        // Paymob HMAC verification - concatenate values in EXACT order
        // Values must be strings exactly as received
        $hmacString = implode('', [
            $data['amount_cents'] ?? '',
            $data['created_at'] ?? '',
            $data['currency'] ?? '',
            $this->boolToString($data['error_occured'] ?? 'false'),
            $this->boolToString($data['has_parent_transaction'] ?? 'false'),
            $data['id'] ?? '',
            $data['integration_id'] ?? '',
            $this->boolToString($data['is_3d_secure'] ?? 'false'),
            $this->boolToString($data['is_auth'] ?? 'false'),
            $this->boolToString($data['is_capture'] ?? 'false'),
            $this->boolToString($data['is_refunded'] ?? 'false'),
            $this->boolToString($data['is_standalone_payment'] ?? 'false'),
            $this->boolToString($data['is_voided'] ?? 'false'),
            $data['order']['id'] ?? $data['order'] ?? '',
            $data['owner'] ?? '',
            $this->boolToString($data['pending'] ?? 'false'),
            $data['source_data']['pan'] ?? '',
            $data['source_data']['sub_type'] ?? '',
            $data['source_data']['type'] ?? '',
            $this->boolToString($data['success'] ?? 'false'),
        ]);

        $calculatedHmac = hash_hmac('sha512', $hmacString, $this->hmacSecret);

        $isValid = hash_equals($calculatedHmac, $receivedHmac);

        // Always log for debugging HMAC issues
        Log::channel('billing')->debug('HMAC Verification Details', [
            'is_valid' => $isValid,
            'hmac_string_length' => strlen($hmacString),
            'received_first_32' => substr($receivedHmac, 0, 32),
            'calculated_first_32' => substr($calculatedHmac, 0, 32),
            'fields_used' => [
                'amount_cents' => $data['amount_cents'] ?? 'missing',
                'created_at' => $data['created_at'] ?? 'missing',
                'currency' => $data['currency'] ?? 'missing',
                'order_id' => $data['order']['id'] ?? $data['order'] ?? 'missing',
                'pan' => $data['source_data']['pan'] ?? 'missing',
                'sub_type' => $data['source_data']['sub_type'] ?? 'missing',
                'type' => $data['source_data']['type'] ?? 'missing',
                'success' => $data['success'] ?? 'missing',
            ],
            'transaction_id' => $data['id'] ?? 'unknown',
        ]);

        if (!$isValid) {
            Log::channel('billing')->warning('HMAC Verification Failed', [
                'received' => substr($receivedHmac, 0, 32) . '...',
                'calculated' => substr($calculatedHmac, 0, 32) . '...',
                'transaction_id' => $data['id'] ?? 'unknown',
            ]);
        }

        return $isValid;
    }

    /**
     * Convert various boolean representations to string 'true' or 'false'
     */
    private function boolToString($value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_string($value)) {
            return strtolower($value) === 'true' ? 'true' : 'false';
        }
        return $value ? 'true' : 'false';
    }

    /**
     * Step 4: Verify transaction status from Paymob (for reconciliation).
     * 
     * @param int $paymobTransactionId
     * @return array Transaction details from Paymob
     * @throws Exception
     */
    public function verifyTransaction(int $paymobTransactionId): array
    {
        $token = $this->authenticate();

        $response = Http::timeout(30)
            ->withHeaders([
                'Authorization' => 'Bearer ' . $token,
            ])
            ->get("{$this->baseUrl}/acceptance/transactions/{$paymobTransactionId}");

        if (!$response->successful()) {
            Log::channel('queue')->error('Paymob Transaction Verification Failed', [
                'transaction_id' => $paymobTransactionId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new Exception('Failed to verify Paymob transaction');
        }

        return $response->json();
    }

    /**
     * Get transaction details by Paymob Order ID.
     * Useful when the callback hasn't happened yet and we only have the order ID.
     * 
     * @param int $paymobOrderId
     * @return array|null The latest transaction or null if none found
     */
    public function getTransactionByOrderId(int $paymobOrderId): ?array
    {
        $token = $this->authenticate();

        // Get order details first
        $response = Http::timeout(30)
            ->withHeaders([
                'Authorization' => 'Bearer ' . $token,
            ])
            ->get("{$this->baseUrl}/ecommerce/orders/{$paymobOrderId}");

        if (!$response->successful()) {
            Log::channel('queue')->error('Paymob Order Lookup Failed', [
                'paymob_order_id' => $paymobOrderId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        }

        $orderData = $response->json();

        Log::channel('queue')->info('Paymob Order Lookup Response', [
            'paymob_order_id' => $paymobOrderId,
            'order_data_keys' => array_keys($orderData),
        ]);

        // Get transactions from order data
        $transactions = $orderData['transactions'] ?? [];

        if (empty($transactions)) {
            Log::channel('queue')->info('No transactions found for order', [
                'paymob_order_id' => $paymobOrderId,
            ]);
            return null;
        }

        // Return the latest transaction (last one in array)
        $latestTransaction = end($transactions);

        Log::channel('queue')->info('Found transaction via order lookup', [
            'paymob_order_id' => $paymobOrderId,
            'transaction_id' => $latestTransaction['id'] ?? 'unknown',
        ]);

        return $latestTransaction;
    }

    /**
     * Process a webhook callback from Paymob.
     * 
     * @param array $data Transaction data
     * @return PaymentTransaction Updated transaction
     * @throws Exception
     */
    public function processCallback(array $data): PaymentTransaction
    {
        $transactionId = $data['id'] ?? null;
        $orderId = $data['order']['id'] ?? null;
        $success = filter_var($data['success'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $pending = filter_var($data['pending'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $transaction = DB::transaction(function () use ($data, $transactionId, $orderId, $success, $pending) {
            // Find the transaction with lock to prevent race conditions during activation
            $transaction = PaymentTransaction::where('paymob_order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if (!$transaction) {
                Log::channel('billing')->error('Transaction not found for callback', [
                    'order_id' => $orderId,
                    'transaction_id' => $transactionId,
                ]);
                throw new Exception('Transaction not found');
            }

            // CRITICAL: Verify the paid amount matches our expected amount
            // Prevents partial-payment attacks where someone pays 1 EGP for a 500 EGP subscription
            $paidAmountCents = (int) ($data['amount_cents'] ?? 0);
            $expectedAmountCents = (int) round($transaction->amount * 100);

            if ($paidAmountCents !== $expectedAmountCents) {
                Log::channel('billing')->error('AMOUNT MISMATCH - POSSIBLE FRAUD', [
                    'transaction_id' => $transactionId,
                    'order_id' => $orderId,
                    'paid_amount_cents' => $paidAmountCents,
                    'expected_amount_cents' => $expectedAmountCents,
                    'difference' => $paidAmountCents - $expectedAmountCents,
                ]);

                $transaction->update([
                    'paymob_transaction_id' => $transactionId,
                    'status' => 'failed',
                    'failure_reason' => "Amount mismatch: paid {$paidAmountCents} cents, expected {$expectedAmountCents} cents",
                    'paymob_response' => $this->maskSensitiveData($data),
                ]);

                return $transaction;
            }

            // Determine status
            $status = 'failed';
            if ($success) {
                $status = 'success';
            } elseif ($pending) {
                $status = 'processing';
            }

            // Build detailed failure reason from Paymob response
            $failureReason = null;
            if (!$success) {
                $failureReason = $this->extractFailureReason($data);

                Log::channel('billing')->warning('Payment Failed - Error Details', [
                    'transaction_id' => $transactionId,
                    'order_id' => $orderId,
                    'failure_reason' => $failureReason,
                    'txn_response_code' => $data['data']['txn_response_code'] ?? null,
                    'acq_response_code' => $data['data']['acq_response_code'] ?? null,
                    'message' => $data['data']['message'] ?? null,
                    'decline_reason' => $data['data']['decline_reason'] ?? null,
                ]);
            }

            // Update transaction with response (masking sensitive data)
            $transaction->update([
                'paymob_transaction_id' => $transactionId,
                'status' => $status,
                'payment_method' => $data['source_data']['type'] ?? 'card',
                'card_brand' => $data['source_data']['sub_type'] ?? null,
                'card_last_four' => $this->extractLastFour($data['source_data']['pan'] ?? ''),
                'failure_reason' => $failureReason,
                'paymob_response' => $this->maskSensitiveData($data),
            ]);

            Log::channel('billing')->info('Payment Callback Processed', [
                'transaction_id' => $transaction->id,
                'paymob_transaction_id' => $transactionId,
                'status' => $status,
                'success' => $success,
                'failure_reason' => $failureReason,
            ]);

            // If successful, activate the table deposit (reservation) or subscription/promotion/pre-order
            if ($success) {
                // Determine if this is a reservation table deposit, order, invoice credit, promotion, or subscription
                $payableType = $transaction->payable_type;

                if ($payableType === 'reservation') {
                    // Release E2: mark table deposit paid and transition the reservation status.
                    // For auto-accept restaurants, move from hold -> accepted with acceptance_type='auto'
                    // after Paymob success; for manual-accept, stay pending until the restaurant accepts.
                    $this->activateReservationTableDeposit($transaction);
                } elseif ($payableType === 'order') {
                    $this->activateOrder($transaction);
                } else {
                    $invoice = $transaction->invoice;
                    if ($invoice && $invoice->credits) {
                        // Release B: a campaign credit top-up
                        $this->activateCredits($transaction);
                    } elseif ($invoice && $invoice->restaurant_promotion_id) {
                        $this->activatePromotion($transaction);
                    } else {
                        $this->activateSubscription($transaction);
                    }
                }
            }

            return $transaction;
        });

        // Release C (B181, B182): the restaurant's share is no longer sent the moment the deposit
        // is paid. It is collected into the weekly payout (WeeklyPayoutService), closed every
        // Thursday at 12:00 PM and sent at 1:00 PM.

        return $transaction;
    }

    /**
     * Activate subscription after successful payment.
     * 
     * @param PaymentTransaction $transaction
     */
    public function activateSubscription(PaymentTransaction $transaction): void
    {
        // Invoice should be retrieved with its own lock if called outside current transaction,
        // but since it's usually called from processCallback which has PaymentTransaction locked,
        // we should still be careful.
        $invoice = $transaction->invoice()->lockForUpdate()->first();
        $subscription = $invoice?->subscription()->lockForUpdate()->first();

        if (!$subscription) {
            Log::channel('billing')->warning('No subscription found for invoice', [
                'invoice_id' => $invoice?->id,
                'transaction_id' => $transaction->id,
            ]);
            return;
        }

        // Idempotency check: don't reactivate if already paid
        if ($invoice->status === 'paid') {
            Log::channel('billing')->info('Subscription already activated, skipping redundant call', [
                'subscription_id' => $subscription->id,
                'invoice_id' => $invoice->id,
            ]);
            return;
        }

        // Update invoice to paid
        $invoice->update([
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        // Calculate subscription dates
        $plan = $subscription->plan;
        $durationDays = $plan?->duration_days ?? 30;

        // SMART RENEWAL: Find the latest expiry date among all active/hold/pending subscriptions
        $latestExpiry = Subscription::where('restaurant_id', $invoice->restaurant_id)
            ->whereIn('status', ['active', 'hold', 'pending'])
            ->where('id', '!=', $subscription->id)
            ->where('expires_at', '>', now())
            ->max('expires_at');

        $startDate = $latestExpiry ? \Carbon\Carbon::parse($latestExpiry) : now();
        $endDate = $startDate->copy()->addDays($durationDays);

        // Determine if restaurant is manually suspended
        $restaurant = $invoice->restaurant;
        $status = ($restaurant && $restaurant->admin_note) ? 'hold' : 'active';

        // Update subscription
        $subscription->update([
            'status' => $status,
            'starts_at' => $startDate,
            'expires_at' => $endDate,
            'expiry_warning_sent' => false,
            'expiry_grace_notified' => false,
            'final_notice_sent' => false,
        ]);

        // Activate restaurant if profile is complete and no admin restrictions
        if ($status === 'active' && $restaurant) {
            $completeness = $restaurant->getProfileCompleteness();
            if ($completeness['is_complete']) {
                $restaurant->update(['is_active' => true]);
            }
        }

        // Release B: the free campaign credits, once, when the restaurant's first subscription is paid.
        if ($restaurant) {
            try {
                app(\App\Services\CreditService::class)->grantFreeCredits($restaurant->id);
            } catch (\Throwable $e) {
                Log::channel('billing')->error('Free credits could not be given', [
                    'restaurant_id' => $restaurant->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::channel('billing')->info('Subscription Activated', [
            'transaction_id' => $transaction->id,
            'invoice_id' => $invoice->id,
            'subscription_id' => $subscription->id,
            'restaurant_id' => $restaurant?->id,
        ]);
    }

    /**
     * Release B: add the bought campaign credits after a successful top-up payment.
     * Safe to call twice: the invoice is marked paid only once.
     */
    public function activateCredits(PaymentTransaction $transaction): void
    {
        $invoice = $transaction->invoice()->lockForUpdate()->first();
        if (!$invoice || !$invoice->credits) {
            return;
        }
        if ($invoice->status === 'paid') {
            Log::channel('billing')->info('Credit top-up already added, skipping redundant call', ['invoice_id' => $invoice->id]);
            return;
        }

        $invoice->update(['status' => 'paid', 'paid_at' => now()]);

        app(\App\Services\CreditService::class)->change((int) $invoice->restaurant_id, (int) $invoice->credits, 'topup', [
            'invoice_id' => $invoice->id,
            'note'       => 'Bought ' . (int) $invoice->credits . ' credits (' . $invoice->invoice_number . ')',
        ]);

        Log::channel('billing')->info('Credits Added via Paymob', [
            'transaction_id' => $transaction->id,
            'invoice_id' => $invoice->id,
            'restaurant_id' => $invoice->restaurant_id,
            'credits' => (int) $invoice->credits,
        ]);
    }

    /**
     * Activate promotion after successful payment.
     * 
     * @param PaymentTransaction $transaction
     */
    public function activatePromotion(PaymentTransaction $transaction): void
    {
        $invoice = $transaction->invoice()->lockForUpdate()->first();
        $promotion = $invoice?->promotion()->lockForUpdate()->first();

        if (!$promotion) {
            Log::channel('billing')->warning('No promotion found for invoice', [
                'invoice_id' => $invoice?->id,
                'transaction_id' => $transaction->id,
            ]);
            return;
        }

        // Idempotency check: don't reactivate if already paid
        if ($invoice->status === 'paid') {
            Log::channel('billing')->info('Promotion already activated, skipping redundant call', [
                'promotion_id' => $promotion->id,
                'invoice_id' => $invoice->id,
            ]);
            return;
        }

        // Update invoice to paid
        $invoice->update([
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        // Determine promotion status based on start date
        $today = now()->toDateString();
        $startDate = $promotion->start_date->toDateString();
        $newStatus = ($startDate <= $today) ? 'active' : 'pending';

        $promotion->update([
            'status' => $newStatus,
        ]);

        Log::channel('billing')->info('Promotion Activated via Paymob', [
            'transaction_id' => $transaction->id,
            'invoice_id' => $invoice->id,
            'promotion_id' => $promotion->id,
        ]);
    }
    /**
     * Release E2: mark table deposit paid after a successful Paymob callback.
     * If the restaurant auto-accepts, move hold -> accepted with acceptance_type='auto'.
     *
     * @param PaymentTransaction $transaction
     */
    public function activateReservationTableDeposit(PaymentTransaction $transaction): void
    {
        if ($transaction->payable_type !== 'reservation') {
            return;
        }

        $reservation = \App\Models\Reservation::where('id', $transaction->payable_id)
            ->with('restaurant')->lockForUpdate()
            ->first();

        if (!$reservation) {
            \Illuminate\Support\Facades\Log::channel('billing')->warning('No reservation found for table deposit', [
                'transaction_id' => $transaction->id,
                'reservation_id' => $transaction->payable_id,
            ]);
            return;
        }

        if ($reservation->table_deposit_status === 'paid') {
            return;
        }

        $update = [
            'table_deposit_status' => 'paid',
            'table_deposit_paid_at' => now(),
            'table_deposit_payment_transaction_id' => $transaction->id,
        ];

        $reservation->update($update);

        if ($reservation->restaurant && $reservation->restaurant->auto_accept && $reservation->status === 'hold') {
            $reservation->update([
                'status' => 'accepted',
                'acceptance_type' => 'auto',
                'requested_at' => now(),
            ]);
            $reservation->refresh();
        }

        // Release E2: a paid table deposit counts as the pre-order replacement too.
        \App\Services\TableDepositService::applyPreOrderReplacement($reservation);

        \Illuminate\Support\Facades\Log::channel('billing')->info('Table deposit activated via Paymob', [
            'transaction_id' => $transaction->id,
            'reservation_id' => $reservation->id,
        ]);
    }

    /**
     * Activate order after successful payment.
     * 
     * @param PaymentTransaction $transaction
     */
    public function activateOrder(PaymentTransaction $transaction): void
    {
        if ($transaction->payable_type !== 'order') {
            return;
        }

        $order = \App\Models\Order::where('id', $transaction->payable_id)->lockForUpdate()->first();
        if (!$order) {
            Log::channel('billing')->warning('No order found for transaction', [
                'transaction_id' => $transaction->id,
                'order_id' => $transaction->payable_id,
            ]);
            return;
        }

        // Idempotency check
        if ($order->payment_status === 'paid') {
            return;
        }

        // Update order
        $order->update([
            'payment_status' => 'paid',
            'paid_at' => now(),
        ]);

        // Release D1: take the Venyo Rewards the diner used on this deposit (once).
        app(\App\Services\LoyaltyService::class)->takeRewards($order);

        // Notify restaurant owner about paid pre-order
        $reservation = $order->reservation;
        if ($reservation) {
            // Release E2: a paid pre-order replaces an unpaid (pending) table deposit.
            \App\Services\TableDepositService::applyPreOrderReplacement($reservation);
        }
        if ($reservation && $reservation->restaurant && $reservation->restaurant->owner) {
            $reservation->restaurant->owner->notifyNow(
                new \App\Notifications\PreOrderPaid($reservation)
            );
        }

        Log::channel('billing')->info('Order Activated via Paymob', [
            'transaction_id' => $transaction->id,
            'order_id' => $order->id,
        ]);
    }

    /**
     * Format phone number for Paymob (must be valid format).
     */
    private function formatPhoneNumber(string $phone): string
    {
        // Remove any non-digit characters except +
        $phone = preg_replace('/[^0-9+]/', '', $phone);

        // Ensure it starts with country code
        if (!str_starts_with($phone, '+')) {
            if (str_starts_with($phone, '0')) {
                $phone = '+2' . $phone;
            } else {
                $phone = '+20' . $phone;
            }
        }

        return $phone;
    }

    /**
     * Extract last 4 digits from card PAN.
     */
    private function extractLastFour(string $pan): ?string
    {
        if (strlen($pan) < 4) {
            return null;
        }
        return substr($pan, -4);
    }

    /**
     * Extract a human-readable failure reason from Paymob callback data.
     * Maps txn_response_code to user-friendly messages.
     *
     * @param array $data Paymob transaction callback data
     * @return string
     */
    private function extractFailureReason(array $data): string
    {
        $responseCode = $data['data']['txn_response_code'] ?? null;
        $message = $data['data']['message'] ?? null;
        $declineReason = $data['data']['decline_reason'] ?? null;

        // Map common Paymob txn_response_codes to user-friendly messages
        $codeMessages = [
            'BLOCKED' => 'Your card has been blocked. Please contact your bank.',
            'DECLINED' => 'Transaction declined by your bank.',
            'INSUFFICIENT_FUNDS' => 'Insufficient funds. Please check your account balance.',
            'AUTHENTICATION_FAILED' => '3D Secure authentication failed. Please try again.',
            'INVALID_CARD_NUMBER' => 'Invalid card number. Please check and try again.',
            'EXPIRED_CARD' => 'Your card has expired. Please use a different card.',
            'DO_NOT_HONOR' => 'Transaction declined by your bank. Please contact them.',
            'INVALID_TRANSACTION' => 'Invalid transaction. Please try again.',
            'EXCEEDS_AMOUNT_LIMIT' => 'Transaction exceeds your card limit.',
            'STOLEN_CARD' => 'This card has been reported. Please contact your bank.',
            'LOST_CARD' => 'This card has been reported. Please contact your bank.',
            'SECURITY_VIOLATION' => 'Security violation detected. Please try a different card.',
            'RESTRICTED_CARD' => 'This card is restricted. Please use a different card.',
            'CARD_NOT_ENROLLED' => 'Your card is not enrolled for online payments.',
            'UNKNOWN' => 'An unexpected error occurred. Please try again.',
        ];

        // Try to match the response code first
        if ($responseCode && isset($codeMessages[$responseCode])) {
            return $codeMessages[$responseCode];
        }

        // Fall back to decline_reason if available
        if ($declineReason && $declineReason !== 'null') {
            return $declineReason;
        }

        // Fall back to the raw message
        if ($message && $message !== 'null') {
            return $message;
        }

        // If we have a response code but no mapping, return it as-is  
        if ($responseCode) {
            return "Payment declined (Code: {$responseCode})";
        }

        return 'Payment failed. Please try again or use a different payment method.';
    }

    /**
     * Mask sensitive data in Paymob response before logging/storing.
     * 
     * @param array $data
     * @return array
     */
    private function maskSensitiveData(array $data): array
    {
        // Mask PAN
        if (isset($data['source_data']['pan'])) {
            $data['source_data']['pan'] = '**** **** **** ' . $this->extractLastFour($data['source_data']['pan']);
        }

        // Remove tokens if any (though usually not in transaction response)
        unset($data['token']);

        return $data;
    }

    /**
     * Create a payment for a pre-order (the online deposit, see Setting::depositPercent()).
     *
     * @param \App\Models\Order $order
     * @return array{iframe_url: string, transaction_id: int}
     * @throws Exception
     */
    public function createPreOrderPayment(\App\Models\Order $order): array
    {
        $token = $this->authenticate();
        $reservation = $order->reservation;
        $restaurant = $reservation->restaurant;
        $customer = $reservation->user;

        // Amount is the online deposit (already calculated on the order)
        $amountCents = (int) round($order->online_amount * 100);

        // Merchant order ID
        $merchantOrderId = $order->order_number . '-' . time();

        // Create Paymob order
        $orderResponse = Http::timeout(30)->post("{$this->baseUrl}/ecommerce/orders", [
            'auth_token' => $token,
            'delivery_needed' => false,
            'amount_cents' => $amountCents,
            'currency' => 'EGP',
            'merchant_order_id' => $merchantOrderId,
            'items' => [
                [
                    'name' => 'Pre-Order for ' . $restaurant->name_en,
                    'amount_cents' => $amountCents,
                    'quantity' => 1,
                ],
            ],
        ]);

        if (!$orderResponse->successful()) {
            Log::channel('billing')->error('Paymob Pre-Order Creation Failed', [
                'order_id' => $order->id,
                'status' => $orderResponse->status(),
                'body' => $orderResponse->body(),
            ]);
            throw new Exception('Failed to create Paymob order for pre-order');
        }

        $paymobOrderId = $orderResponse->json('id');

        // Get payment key
        $billingData = [
            'first_name' => $customer?->name ?? 'Guest',
            'last_name' => 'Customer',
            'email' => $customer?->email ?? 'guest@venyo.com',
            'phone_number' => $this->formatPhoneNumber($customer?->phone ?? '+201000000000'),
            'apartment' => 'N/A',
            'floor' => 'N/A',
            'street' => 'N/A',
            'building' => 'N/A',
            'shipping_method' => 'N/A',
            'postal_code' => 'N/A',
            'city' => 'Cairo',
            'state' => 'Cairo',
            'country' => 'EG',
        ];

        $keyResponse = Http::timeout(30)->post("{$this->baseUrl}/acceptance/payment_keys", [
            'auth_token' => $token,
            'amount_cents' => $amountCents,
            'expiration' => config('paymob.payment_key_expiration', 3600),
            'order_id' => $paymobOrderId,
            'billing_data' => $billingData,
            'currency' => 'EGP',
            'integration_id' => (int) $this->integrationId,
            'lock_order_when_paid' => true,
        ]);

        if (!$keyResponse->successful()) {
            Log::channel('billing')->error('Paymob Pre-Order Payment Key Failed', [
                'order_id' => $order->id,
                'paymob_order_id' => $paymobOrderId,
                'status' => $keyResponse->status(),
                'body' => $keyResponse->body(),
            ]);
            throw new Exception('Failed to generate payment key for pre-order');
        }

        $paymentKey = $keyResponse->json('token');

        // Create PaymentTransaction record
        $transaction = PaymentTransaction::create([
            'restaurant_id' => $restaurant->id,
            'invoice_id' => null, // No invoice for pre-orders
            'paymob_order_id' => $paymobOrderId,
            'amount' => $order->online_amount,
            'currency' => 'EGP',
            'status' => 'pending',
            'payable_type' => 'order',
            'payable_id' => $order->id,
        ]);

        // Link transaction to order
        $order->update(['payment_transaction_id' => $transaction->id]);

        Log::channel('billing')->info('Pre-Order Payment Initiated', [
            'order_id' => $order->id,
            'transaction_id' => $transaction->id,
            'paymob_order_id' => $paymobOrderId,
        ]);

        return [
            'iframe_url' => $this->getIframeUrl($paymentKey),
            'transaction_id' => $transaction->id,
        ];
    }

    /**
     * Release E2: create a Paymob payment for a reservation's table deposit.
     * payable_type='reservation', payable_id=reservation.id, 0% Venyo commission.
     *
     * @param \App\Models\Reservation $reservation
     * @return array{iframe_url: string, transaction_id: int}
     * @throws Exception
     */
    public function createTableDepositPayment(\App\Models\Reservation $reservation): array
    {
        $token = $this->authenticate();
        $restaurant = $reservation->restaurant;
        $customer = $reservation->user;

        if (!$restaurant) {
            throw new Exception('Restaurant not found for table deposit');
        }

        $amountCents = (int) round((float) $reservation->table_deposit_amount * 100);
        if ($amountCents <= 0) {
            throw new Exception('Invalid table deposit amount');
        }

        $merchantOrderId = 'TD-' . $reservation->id . '-' . time();

        $orderResponse = Http::timeout(30)->post("{$this->baseUrl}/ecommerce/orders", [
            'auth_token' => $token,
            'delivery_needed' => false,
            'amount_cents' => $amountCents,
            'currency' => 'EGP',
            'merchant_order_id' => $merchantOrderId,
            'items' => [
                [
                    'name' => 'Table deposit for ' . $restaurant->name_en,
                    'amount_cents' => $amountCents,
                    'quantity' => 1,
                ],
            ],
        ]);

        if (!$orderResponse->successful()) {
            Log::channel('billing')->error('Paymob Table Deposit Order Creation Failed', [
                'reservation_id' => $reservation->id,
                'status' => $orderResponse->status(),
                'body' => $orderResponse->body(),
            ]);
            throw new Exception('Failed to create Paymob order for table deposit');
        }

        $paymobOrderId = $orderResponse->json('id');

        $billingData = [
            'first_name' => $customer?->name ?? 'Guest',
            'last_name' => 'Customer',
            'email' => $customer?->email ?? 'guest@venyo.com',
            'phone_number' => $this->formatPhoneNumber($customer?->phone ?? '+201000000000'),
            'apartment' => 'N/A',
            'floor' => 'N/A',
            'street' => 'N/A',
            'building' => 'N/A',
            'shipping_method' => 'N/A',
            'postal_code' => 'N/A',
            'city' => 'Cairo',
            'state' => 'Cairo',
            'country' => 'EG',
        ];

        $keyResponse = Http::timeout(30)->post("{$this->baseUrl}/acceptance/payment_keys", [
            'auth_token' => $token,
            'amount_cents' => $amountCents,
            'expiration' => config('paymob.payment_key_expiration', 3600),
            'order_id' => $paymobOrderId,
            'billing_data' => $billingData,
            'currency' => 'EGP',
            'integration_id' => (int) $this->integrationId,
            'lock_order_when_paid' => true,
        ]);

        if (!$keyResponse->successful()) {
            Log::channel('billing')->error('Paymob Table Deposit Payment Key Failed', [
                'reservation_id' => $reservation->id,
                'paymob_order_id' => $paymobOrderId,
                'status' => $keyResponse->status(),
                'body' => $keyResponse->body(),
            ]);
            throw new Exception('Failed to generate payment key for table deposit');
        }

        $paymentKey = $keyResponse->json('token');

        $transaction = PaymentTransaction::create([
            'restaurant_id' => $restaurant->id,
            'invoice_id' => null,
            'paymob_order_id' => $paymobOrderId,
            'amount' => $reservation->table_deposit_amount,
            'currency' => 'EGP',
            'status' => 'pending',
            'payable_type' => 'reservation',
            'payable_id' => $reservation->id,
        ]);

        $reservation->update(['table_deposit_payment_transaction_id' => $transaction->id]);

        Log::channel('billing')->info('Table Deposit Payment Initiated', [
            'reservation_id' => $reservation->id,
            'transaction_id' => $transaction->id,
            'paymob_order_id' => $paymobOrderId,
        ]);

        return [
            'iframe_url' => $this->getIframeUrl($paymentKey),
            'transaction_id' => $transaction->id,
        ];
    }
}

