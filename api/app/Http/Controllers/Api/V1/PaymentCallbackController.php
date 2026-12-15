<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use App\Notifications\PaymentSuccessNotification;
use App\Notifications\PaymentFailedNotification;
use App\Notifications\OrderPaymentSuccess;
use App\Notifications\OrderPaymentFailed;
use App\Services\PaymobService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class PaymentCallbackController extends Controller
{
    private PaymobService $paymobService;

    public function __construct(PaymobService $paymobService)
    {
        $this->paymobService = $paymobService;
    }

    /**
     * Handle Paymob webhook callback (POST).
     * This is called by Paymob servers - NO AUTHENTICATION.
     * Security is ensured via HMAC signature verification.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function handleCallback(Request $request): JsonResponse
    {
        Log::channel('billing')->info('Paymob Callback Received', [
            'ip' => $request->ip(),
            'has_obj' => $request->has('obj'),
            'has_hmac' => $request->has('hmac'),
        ]);

        try {
            // Parse the transaction data
            $data = $request->input('obj', []);
            $hmac = $request->input('hmac', '');

            // Validate required fields
            if (empty($data) || empty($hmac)) {
                Log::channel('billing')->warning('Invalid callback - missing data or hmac', [
                    'ip' => $request->ip(),
                ]);
                return response()->json(['status' => 'invalid_request'], 400);
            }

            $orderId = $data['order']['id'] ?? (is_numeric($data['order'] ?? null) ? $data['order'] : null);
            $transaction = $orderId ? PaymentTransaction::where('paymob_order_id', $orderId)->first() : null;

            if (!$transaction) {
                // If order_id is null, this is likely a 3DS intermediate callback — not an error
                if (!$orderId) {
                    Log::channel('billing')->info('Ignoring intermediate Paymob callback (no order ID)', [
                        'paymob_transaction_id' => $data['id'] ?? null,
                        'ip' => $request->ip(),
                    ]);
                    return response()->json(['status' => 'acknowledged'], 200);
                }

                Log::channel('billing')->error('Transaction not found for callback', [
                    'order_id' => $orderId,
                    'transaction_id' => $data['id'] ?? null,
                ]);
                return response()->json(['status' => 'not_found'], 404);
            }

            // CRITICAL: Verify HMAC signature before processing
            $isValid = $this->paymobService->verifyHmac($data, $hmac);

            // Update HMAC verification status
            $transaction->update([
                'hmac_hash' => $hmac,
                'hmac_verified' => $isValid,
            ]);

            if (!$isValid) {
                Log::channel('billing')->error('HMAC verification failed - POSSIBLE FRAUD ATTEMPT', [
                    'order_id' => $orderId,
                    'transaction_id' => $data['id'] ?? null,
                    'ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);

                // ALWAYS reject invalid HMAC - never process unverified payments
                return response()->json(['status' => 'invalid_signature'], 403);
            }

            // Process the callback (updates transaction and activates subscription if successful)
            $transaction = $this->paymobService->processCallback($data);

            // Send email notifications asynchronously
            $this->sendNotifications($transaction);

            Log::channel('billing')->info('Callback processed successfully', [
                'transaction_id' => $transaction->id,
                'status' => $transaction->status,
                'is_successful' => $transaction->isSuccessful(),
            ]);

            return response()->json(['status' => 'success']);

        } catch (\Exception $e) {
            Log::channel('billing')->error('Callback Processing Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Return 200 to prevent endless retries
            return response()->json(['status' => 'error', 'message' => 'Internal error'], 200);
        }
    }
    public function handleReturn(Request $request)
    {
        $success = $request->input('success') === 'true';
        $orderId = $request->input('order');
        $paymobTransactionId = $request->input('id');
        $hmac = $request->input('hmac');

        Log::channel('billing')->info('Payment Return (User Redirect)', [
            'success' => $success,
            'order_id' => $orderId,
            'paymob_transaction_id' => $paymobTransactionId,
            'has_hmac' => !empty($hmac),
        ]);

        // Find our transaction
        $transaction = PaymentTransaction::where('paymob_order_id', $orderId)->first();

        if (!$transaction) {
            Log::channel('billing')->warning('Return redirect for unknown order', [
                'order_id' => $orderId,
                'ip' => $request->ip(),
            ]);

            $frontendUrl = config('paymob.return_url');
            $errorRef = base64_encode(json_encode(['s' => 0, 'e' => 'unknown_order']));
            return redirect("{$frontendUrl}?ref={$errorRef}");
        }

        // If the POST webhook already processed this transaction, just redirect
        // Don't overwrite the data the webhook set (e.g. failure_reason, card details)
        if (in_array($transaction->status, ['success', 'failed'])) {
            Log::channel('billing')->info('Transaction already processed by webhook, redirecting', [
                'transaction_id' => $transaction->id,
                'status' => $transaction->status,
            ]);
            return $this->redirectToPaymentResult($transaction, $transaction->status === 'success');
        }

        // Webhook hasn't processed yet — update from GET params as fallback
        $hmacValid = false;
        if ($hmac) {
            $hmacValid = $this->verifyHmacFromQueryParams($request, $hmac);
        }

        $status = $success ? 'success' : 'failed';

        // Build failure reason from GET params (less detailed than webhook, but better than nothing)
        $failureReason = null;
        if (!$success) {
            $failureReason = $request->input('data_message')
                ?? $request->input('data.message')
                ?? 'Payment declined';
        }

        $transaction->update([
            'paymob_transaction_id' => $paymobTransactionId,
            'status' => $status,
            'payment_method' => $request->input('source_data_type', $request->input('source_data.type', 'card')),
            'card_brand' => $request->input('source_data_sub_type', $request->input('source_data.sub_type')),
            'card_last_four' => $request->input('source_data_pan', $request->input('source_data.pan')),
            'failure_reason' => $failureReason,
            'hmac_hash' => $hmac,
            'hmac_verified' => $hmacValid,
            'paymob_response' => $request->all(),
        ]);

        // Only activate from GET redirect if HMAC is verified (security)
        if ($success && $hmacValid) {
            try {
                if ($transaction->payable_type === 'reservation') {
                    $this->paymobService->activateReservationTableDeposit($transaction);
                } elseif ($transaction->payable_type === 'order') {
                    $this->paymobService->activateOrder($transaction);
                } elseif ($transaction->invoice && $transaction->invoice->credits) {
                    // Release B: a campaign credit top-up
                    $this->paymobService->activateCredits($transaction);
                } elseif ($transaction->invoice && $transaction->invoice->restaurant_promotion_id) {
                    $this->paymobService->activatePromotion($transaction);
                } else {
                    $this->paymobService->activateSubscription($transaction);
                }

                $this->sendNotifications($transaction->fresh());

                Log::channel('billing')->info('Activation completed from redirect', [
                    'transaction_id' => $transaction->id,
                    'payable_type' => $transaction->payable_type,
                    'hmac_verified' => $hmacValid,
                ]);
            } catch (\Exception $e) {
                Log::channel('billing')->error('Error during activation from redirect', [
                    'error' => $e->getMessage(),
                    'transaction_id' => $transaction->id,
                ]);
            }
        }

        return $this->redirectToPaymentResult($transaction, $success);
    }

    /**
     * Redirect user to appropriate payment result page based on payment type.
     */
    private function redirectToPaymentResult(PaymentTransaction $transaction, bool $success): \Illuminate\Http\RedirectResponse
    {
        $paymentRef = base64_encode(json_encode([
            'r' => $transaction->hashed_id,
            's' => $success ? 1 : 0,
            'ts' => time(),
        ]));

        // Determine redirect URL based on payment type
        if ($transaction->payable_type === 'order') {
            // Customer pre-order payment - redirect back to pre-order page
            $order = \App\Models\Order::find($transaction->payable_id);
            if ($order && $order->reservation) {
                $reservationHashedId = $order->reservation->hashed_id;
                $frontendBaseUrl = rtrim(config('app.frontend_url', 'https://venyo.site'), '/');
                $customerUrl = "{$frontendBaseUrl}/customer/pre-order.html?reservation_id={$reservationHashedId}&payment=" . ($success ? 'success' : 'failed');
                return redirect($customerUrl);
            }
        }

        // Release E2: table-deposit payment - return to the reservation details page
        if ($transaction->payable_type === 'reservation') {
            $reservation = \App\Models\Reservation::find($transaction->payable_id);
            if ($reservation) {
                $frontendBaseUrl = rtrim(config('app.frontend_url', 'https://venyo.site'), '/');
                $customerUrl = "{$frontendBaseUrl}/customer/reservation-details.html?reservation_id={$reservation->hashed_id}&payment=" . ($success ? 'success' : 'failed');
                return redirect($customerUrl);
            }
        }

        // Default: restaurant payment result page
        $frontendUrl = config('paymob.return_url');
        return redirect("{$frontendUrl}?ref={$paymentRef}");
    }

    /**
     * Verify HMAC from query parameters (GET redirect format).
     * Paymob uses a specific order of fields for HMAC calculation.
     */
    private function verifyHmacFromQueryParams(Request $request, string $receivedHmac): bool
    {
        $hmacSecret = config('paymob.hmac_secret');

        // IMPORTANT: Paymob sends flat params with underscores, not nested with dots!
        // e.g., "source_data_pan" not "source_data.pan"
        $fields = [
            'amount_cents' => $request->input('amount_cents', ''),
            'created_at' => $request->input('created_at', ''),
            'currency' => $request->input('currency', ''),
            'error_occured' => $request->input('error_occured', 'false'),
            'has_parent_transaction' => $request->input('has_parent_transaction', 'false'),
            'id' => $request->input('id', ''),
            'integration_id' => $request->input('integration_id', ''),
            'is_3d_secure' => $request->input('is_3d_secure', 'false'),
            'is_auth' => $request->input('is_auth', 'false'),
            'is_capture' => $request->input('is_capture', 'false'),
            'is_refunded' => $request->input('is_refunded', 'false'),
            'is_standalone_payment' => $request->input('is_standalone_payment', 'true'),
            'is_voided' => $request->input('is_voided', 'false'),
            'order' => $request->input('order', ''),
            'owner' => $request->input('owner', ''),
            'pending' => $request->input('pending', 'false'),
            // These use underscore in GET params, not dot notation!
            'source_data_pan' => $request->input('source_data_pan', ''),
            'source_data_sub_type' => $request->input('source_data_sub_type', ''),
            'source_data_type' => $request->input('source_data_type', ''),
            'success' => $request->input('success', 'false'),
        ];

        // Build HMAC string
        $hmacString = implode('', array_values($fields));

        $calculatedHmac = hash_hmac('sha512', $hmacString, $hmacSecret);
        $isValid = hash_equals($calculatedHmac, $receivedHmac);

        if (!$isValid) {
            Log::channel('billing')->warning('HMAC Verification Failed', [
                'order_id' => $request->input('order'),
                'received_first_32' => substr($receivedHmac, 0, 32),
                'calculated_first_32' => substr($calculatedHmac, 0, 32),
            ]);
        }

        return $isValid;
    }

    /**
     * Send email notifications based on transaction result.
     *
     * @param PaymentTransaction $transaction
     */
    private function sendNotifications(PaymentTransaction $transaction): void
    {
        $owner = $transaction->restaurant?->owner;
        $payableType = $transaction->payable_type;

        try {
            Log::channel('billing')->info('Dispatching payment notifications...', [
                'transaction_id' => $transaction->id,
                'payable_type' => $payableType,
                'status' => $transaction->status,
            ]);

            // Case 1: Pre-Order Payment (Notify Customer)
            if ($payableType === 'order') {
                $order = \App\Models\Order::find($transaction->payable_id);
                $customer = $order?->reservation?->user;

                if ($customer) {
                    if ($transaction->isSuccessful()) {
                        $customer->notify(new OrderPaymentSuccess($order));
                    } else if ($transaction->status === 'failed') {
                        $customer->notify(new OrderPaymentFailed($order, $transaction->failure_reason));
                    }
                }
            }
            // Case 2: Subscription/Promotion Payment (Notify Restaurant Owner)
            else if ($owner) {
                if ($transaction->isSuccessful()) {
                    $owner->notify(new PaymentSuccessNotification($transaction));
                } else if ($transaction->status === 'failed') {
                    $owner->notify(new PaymentFailedNotification($transaction));
                }
            }
        } catch (\Exception $e) {
            Log::channel('billing')->error('Failed to dispatch payment notification', [
                'transaction_id' => $transaction->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Webhook for processed transactions (optional - some Paymob integrations use this).
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function handleProcessed(Request $request): JsonResponse
    {
        // Same as callback, just a different endpoint name
        return $this->handleCallback($request);
    }
}
