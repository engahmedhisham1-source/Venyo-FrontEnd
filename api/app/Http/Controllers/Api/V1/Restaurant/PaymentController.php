<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Invoice;
use App\Models\PaymentTransaction;
use App\Services\PaymobService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentController extends BaseController
{
    private PaymobService $paymobService;

    public function __construct(PaymobService $paymobService)
    {
        $this->paymobService = $paymobService;
    }

    /**
     * Initiate payment for an invoice.
     * Returns iFrame URL for frontend popup display.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function initiatePayment(Request $request): JsonResponse
    {
        $request->validate([
            'invoice_id' => 'required|integer|exists:invoices,id',
        ]);

        $restaurant = $request->user()->restaurant;

        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        // Find the invoice - must belong to this restaurant and be unpaid
        $invoice = Invoice::where('id', $request->invoice_id)
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('status', ['pending', 'unpaid'])
            ->first();

        if (!$invoice) {
            return $this->error('Invoice not found or already paid', 404);
        }

        // Check if there's already a pending transaction for this invoice
        $existingPending = PaymentTransaction::where('invoice_id', $invoice->id)
            ->where('status', 'pending')
            ->where('created_at', '>', now()->subHour()) // Within last hour
            ->first();

        if ($existingPending) {
            // Return existing iFrame URL if still valid
            try {
                $paymentKey = $this->paymobService->getPaymentKey($invoice, (int) $existingPending->paymob_order_id);
                $iframeUrl = $this->paymobService->getIframeUrl($paymentKey);

                return $this->success([
                    'iframe_url' => $iframeUrl,
                    'transaction_ref' => $existingPending->hashed_id,
                    'order_id' => $existingPending->paymob_order_id,
                ], 'Payment session resumed');
            } catch (\Exception $e) {
                // If resuming fails, continue to create new transaction
                $existingPending->markAsFailed('Session expired');
            }
        }

        try {
            return DB::transaction(function () use ($invoice, $restaurant, $request) {
                // Step 1: Create Paymob order
                $orderResponse = $this->paymobService->createOrder($invoice);
                $paymobOrderId = $orderResponse['id'];

                // Step 2: Get payment key
                $paymentKey = $this->paymobService->getPaymentKey($invoice, $paymobOrderId);

                // Step 3: Create transaction record for tracking
                $transaction = PaymentTransaction::create([
                    'invoice_id' => $invoice->id,
                    'restaurant_id' => $restaurant->id,
                    'paymob_order_id' => (string) $paymobOrderId,
                    'amount' => $invoice->amount,
                    'currency' => 'EGP',
                    'status' => 'pending',
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);

                // Step 4: Get iFrame URL
                $iframeUrl = $this->paymobService->getIframeUrl($paymentKey);

                Log::channel('billing')->info('Payment Initiated', [
                    'invoice_id' => $invoice->id,
                    'transaction_id' => $transaction->id,
                    'paymob_order_id' => $paymobOrderId,
                    'restaurant_id' => $restaurant->id,
                ]);

                return $this->success([
                    'iframe_url' => $iframeUrl,
                    'transaction_ref' => $transaction->hashed_id,
                    'order_id' => $paymobOrderId,
                ], 'Payment initiated successfully');
            });
        } catch (\Exception $e) {
            Log::channel('billing')->error('Payment Initiation Failed', [
                'invoice_id' => $invoice->id,
                'restaurant_id' => $restaurant->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->error('Failed to initiate payment. Please try again later.', 500);
        }
    }

    /**
     * Check the status of a payment transaction.
     * Accepts hashed transaction ID for security.
     *
     * @param Request $request
     * @param string $transactionRef - Hashed transaction ID
     * @return JsonResponse
     */
    public function checkStatus(Request $request, string $transactionRef): JsonResponse
    {
        $restaurant = $request->user()->restaurant;

        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        // Decode the hashed transaction ID
        $transactionId = PaymentTransaction::decodeHashedId($transactionRef);

        if (!$transactionId) {
            return $this->error('Invalid transaction reference', 400);
        }

        $transaction = PaymentTransaction::with('invoice:id,invoice_number')
            ->where('id', $transactionId)
            ->where('restaurant_id', $restaurant->id)
            ->first();

        if (!$transaction) {
            return $this->error('Transaction not found', 404);
        }

        return $this->success([
            'ref' => $transaction->hashed_id,
            'status' => $transaction->status,
            'is_successful' => $transaction->isSuccessful(),
            'is_verified' => $transaction->isVerified(),
            'invoice_number' => $transaction->invoice?->invoice_number,
            'amount' => $transaction->amount,
            'currency' => $transaction->currency,
            'payment_method' => $transaction->payment_method,
            'card_brand' => $transaction->card_brand,
            'masked_card' => $transaction->masked_card,
            'failure_reason' => $transaction->failure_reason,
            'created_at' => $transaction->created_at->toISOString(),
        ], 'Transaction status retrieved');
    }

    /**
     * List payment transactions for the authenticated restaurant.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function history(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;

        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        $transactions = PaymentTransaction::where('restaurant_id', $restaurant->id)
            ->with('invoice:id,invoice_number,amount,status')
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get()
            ->map(function ($t) {
                return [
                    'id' => $t->id,
                    'invoice_number' => $t->invoice?->invoice_number,
                    'amount' => $t->amount,
                    'status' => $t->status,
                    'payment_method' => $t->payment_method,
                    'card_brand' => $t->card_brand,
                    'masked_card' => $t->masked_card,
                    'created_at' => $t->created_at->toISOString(),
                ];
            });

        return $this->success($transactions, 'Payment history retrieved');
    }
}
