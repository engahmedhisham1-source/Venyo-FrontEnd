<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ReconcilePayments extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'payment:reconcile';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reconcile pending Paymob transactions';

    /**
     * Execute the console command.
     */
    public function handle(\App\Services\PaymobService $paymobService)
    {
        $this->info('Starting payment reconciliation...');

        Log::channel('queue')->info('PAYMENT_RECONCILIATION_START', [
            'date' => now()->toDateTimeString(),
        ]);

        $stats = [
            'found' => 0,
            'succeeded' => 0,
            'failed' => 0,
            'pending' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];

        // Find pending or processing transactions created between 15 mins and 48 hours ago
        $transactions = \App\Models\PaymentTransaction::whereIn('status', ['pending', 'processing'])
            ->where('created_at', '<', now()->subMinutes(15))
            ->where('created_at', '>', now()->subHours(48))
            ->whereNotNull('paymob_order_id')
            ->get();

        if ($transactions->isEmpty()) {
            $this->info('No transactions found for reconciliation.');
            Log::channel('queue')->info('PAYMENT_RECONCILIATION_SUMMARY', $stats);
            return 0;
        }

        $stats['found'] = $transactions->count();
        $this->info("Found {$stats['found']} transactions to check.");

        foreach ($transactions as $transaction) {
            try {
                $paymobData = null;

                if ($transaction->paymob_transaction_id) {
                    $this->comment("Verifying Paymob transaction: {$transaction->paymob_transaction_id}");
                    $paymobData = $paymobService->verifyTransaction($transaction->paymob_transaction_id);
                } elseif ($transaction->paymob_order_id) {
                    $this->comment("Missing transaction ID, checking by order ID: {$transaction->paymob_order_id}");
                    $paymobData = $paymobService->getTransactionByOrderId($transaction->paymob_order_id);

                    if (!$paymobData) {
                        // Handle Abandoned Payments: If no transaction found and order is old (> 6 hours)
                        if ($transaction->created_at->lt(now()->subHours(6))) {
                            $this->warn("Payment abandoned for order: {$transaction->paymob_order_id}. Marking as failed.");
                            $transaction->update([
                                'status' => 'failed',
                                'failure_reason' => 'Abandoned by customer (Timeout)',
                            ]);
                            $stats['failed']++;
                        } else {
                            $this->line("No transaction yet for order: {$transaction->paymob_order_id}. Still within timeout window.");
                            $stats['skipped']++;
                        }
                        continue;
                    }

                    // Update local record with the discovered transaction ID
                    $transaction->update([
                        'paymob_transaction_id' => $paymobData['id'],
                    ]);
                    $this->info("Found and updated transaction ID: {$paymobData['id']} for Order: {$transaction->paymob_order_id}");
                } else {
                    $this->warn("Transaction #{$transaction->id} has neither transaction ID nor order ID. Skipping.");
                    $stats['skipped']++;
                    continue;
                }

                // Check if payment was successful
                $isSuccess = filter_var($paymobData['success'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if ($isSuccess) {
                    $this->info("Transaction #{$transaction->id} succeeded on Paymob. Processing activation logic.");
                    $paymobService->processCallback($paymobData);
                    $stats['succeeded']++;
                } else {
                    // Check if it's failed or still pending
                    $isPending = filter_var($paymobData['pending'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    if (!$isPending) {
                        $this->warn("Transaction #{$transaction->id} failed on Paymob. Updating status.");
                        $transaction->update([
                            'status' => 'failed',
                            'failure_reason' => $paymobData['data']['message'] ?? 'Payment failed (Reconciled)',
                            'paymob_response' => $paymobData
                        ]);
                        $stats['failed']++;
                    } else {
                        $this->line("Transaction #{$transaction->id} is still pending on Paymob.");
                        $stats['pending']++;
                    }
                }

            } catch (\Exception $e) {
                $this->error("Failed to reconcile transaction #{$transaction->id}: {$e->getMessage()}");
                Log::channel('billing')->error('Reconciliation error', [
                    'transaction_id' => $transaction->id,
                    'error' => $e->getMessage()
                ]);
                $stats['errors']++;
            }
        }

        Log::channel('queue')->info('PAYMENT_RECONCILIATION_SUMMARY', $stats);
        $this->info('Payment reconciliation finished.');
        return 0;
    }
}
