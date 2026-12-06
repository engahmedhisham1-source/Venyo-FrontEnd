<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Payout;
use App\Services\AdminAlert;
use App\Services\PayoutManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Release B: a restaurant's share that could not be sent (for example the Payouts account was
 * empty) is tried again automatically, and Venyo's owner gets an e-mail listing what is still owed.
 */
class RetryPayouts extends Command
{
    protected $signature = 'payouts:retry {--force : retry now, ignoring the waiting time between tries}';

    protected $description = 'Retry failed restaurant payouts and e-mail Venyo about the ones still unpaid';

    public const MAX_ATTEMPTS = 12;      // quick tries; after them one try every 6 hours
    public const WAIT_MINUTES = 30;      // between two tries of the same payout

    public function handle(PayoutManager $manager): int
    {
        // A payout is tried every 30 minutes for its first 12 tries, then every 6 hours, for 30 days.
        $due = Payout::whereIn('status', ['failed', 'skipped'])
            ->where('attempts', '<', 200)
            ->where('created_at', '>=', now()->subDays(30))
            ->orderBy('id')
            ->get()
            ->filter(function (Payout $p) {
                if ($this->option('force')) {
                    return true;
                }
                $wait = ($p->status === 'skipped' || $p->attempts >= self::MAX_ATTEMPTS) ? 360 : self::WAIT_MINUTES;
                return $p->updated_at <= now()->subMinutes($wait);
            })
            ->take(25);

        $paid = 0;
        foreach ($due as $payout) {
            // "Skipped" for a reason that a new try cannot change is left alone.
            if ($payout->status === 'skipped' && !$this->worthRetrying((string) $payout->status_description)) {
                continue;
            }
            // Paymob never answered for this one: sending again could pay the restaurant twice.
            if (str_starts_with((string) $payout->status_description, PayoutManager::UNCONFIRMED)) {
                continue;
            }
            try {
                if ($payout->payout_batch_id) {
                    // Release C: a weekly line (one restaurant, many orders).
                    $result = $manager->sendBatchPayout($payout);
                } else {
                    // An old one-order payout from before Release C.
                    $order = Order::find($payout->order_id);
                    if (!$order || $order->payment_status !== 'paid') {
                        continue;
                    }
                    $result = $manager->payoutForOrder($order);
                }
                if ($result && in_array($result->status, ['success', 'pending'], true)) {
                    $paid++;
                } elseif ($result && $result->status === 'skipped') {
                    // Count the try, so a payout that keeps being skipped does not loop for ever.
                    $result->increment('attempts');
                }
            } catch (\Throwable $e) {
                Log::channel('billing')->error('Payout retry error', ['payout_id' => $payout->id, 'error' => $e->getMessage()]);
            }
        }

        $this->sendUnpaidAlert();
        $this->info("Payouts retried: {$due->count()}, now sent: {$paid}");

        return self::SUCCESS;
    }

    protected function worthRetrying(string $reason): bool
    {
        return str_contains($reason, 'no complete payout account') || str_contains($reason, 'Payouts disabled');
    }

    /** One e-mail, at most every 3 hours, while anything is still unpaid. */
    protected function sendUnpaidAlert(): void
    {
        $unpaid = Payout::with('restaurant:id,name_en')
            ->where(function ($q) {
                $q->where('status', 'failed')
                    ->orWhere(fn($s) => $s->where('status', 'skipped')
                        ->where(fn($r) => $r->where('status_description', 'like', '%no complete payout account%')
                            ->orWhere('status_description', 'like', '%Payouts disabled%')));
            })
            ->where('created_at', '>=', now()->subDays(30))
            ->orderBy('id')
            ->get();

        if ($unpaid->isEmpty()) {
            Cache::forget('payout_alert_signature');
            return;
        }

        // Send when the list changed, or every 3 hours while it stays the same.
        $signature = md5($unpaid->pluck('id')->implode(','));
        $last = Cache::get('payout_alert_signature');
        if ($last && $last['signature'] === $signature && $last['at'] > now()->subHours(3)->timestamp) {
            return;
        }

        $lines = $unpaid->map(function (Payout $p) {
            return '- ' . ($p->restaurant->name_en ?? ('Restaurant #' . $p->restaurant_id))
                . ': ' . number_format((float) $p->amount, 2) . ' EGP ('
                . ($p->payout_batch_id ? 'weekly payout, ' . $p->orders_count . ' orders' : 'order #' . $p->order_id)
                . ', tries: ' . $p->attempts . ')'
                . "\n  Reason: " . mb_substr((string) $p->status_description, 0, 200)
                . (str_starts_with((string) $p->status_description, PayoutManager::UNCONFIRMED)
                    ? "\n  CHECK THIS ONE BY HAND in the Paymob Payouts dashboard: Paymob did not answer, so the website will NOT send it again by itself."
                    : '');
        })->implode("\n");

        $total = number_format((float) $unpaid->sum('amount'), 2);
        $sent = AdminAlert::send(
            $unpaid->count() . ' restaurant payout(s) not sent, ' . $total . ' EGP',
            "These restaurant shares could not be sent from the Paymob Payouts account:\n\n$lines\n\n"
            . "Total still owed: $total EGP.\n\n"
            . "The usual reason is that the Payouts account does not have enough money. After you top it up, "
            . "the website tries again by itself every " . self::WAIT_MINUTES . " minutes for the first " . self::MAX_ATTEMPTS . " tries, then every 6 hours, for 30 days. "
            . "A restaurant with no payout account must fill it in its dashboard (Settings)."
        );

        if ($sent) {
            Cache::put('payout_alert_signature', ['signature' => $signature, 'at' => now()->timestamp], now()->addDay());
        }
    }
}
