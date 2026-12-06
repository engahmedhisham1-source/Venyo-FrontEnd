<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Models\Restaurant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UpdateSubscriptionStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'subscriptions:update-status';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Expire reached subscriptions and update restaurant status';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $now = now();
        $this->info("Checking for expired subscriptions at: $now");

        Log::channel('queue')->info('SUBSCRIPTION_STATUS_UPDATE', [
            'date' => $now,
            'message' => 'start subscription status update',
        ]);

        DB::transaction(function () use ($now) {
            // 1. Renewal reminders: one three days out, another one day out.
            //    Each stage has its own stamp so the two never collapse into one.
            $warningStages = [
                3 => 'warning_3d_sent_at',
                1 => 'warning_1d_sent_at',
            ];

            $warningsSent = 0;

            foreach ($warningStages as $daysLeft => $column) {
                $dueSubs = Subscription::where('status', 'active')
                    ->where('expires_at', '>', $now)
                    ->where('expires_at', '<=', $now->copy()->addDays($daysLeft))
                    ->whereNull($column)
                    ->with('restaurant.owner')
                    ->get();

                foreach ($dueSubs as $sub) {
                    if (!$sub->restaurant || !$sub->restaurant->owner) {
                        continue;
                    }

                    $sub->restaurant->owner->notify(
                        new \App\Notifications\SubscriptionWarningNotification($sub, $daysLeft)
                    );

                    $sub->update([$column => $now, 'expiry_warning_sent' => true]);
                    $warningsSent++;

                    Log::channel('billing')->info('SUBSCRIPTION_EXPIRY_WARNING_SENT', [
                        'restaurant_id' => $sub->restaurant_id,
                        'subscription_id' => $sub->id,
                        'days_left' => $daysLeft,
                        'expires_at' => $sub->expires_at,
                    ]);

                    $this->info("Sent {$daysLeft}-day warning to restaurant: {$sub->restaurant->name_en}");
                }
            }

            // 2. Expiry Logic: Immediately deactivate on expiry (NO grace period)
            $expiredSubs = Subscription::where('status', 'active')
                ->where('expires_at', '<', $now)
                ->with('restaurant.owner')
                ->get();

            foreach ($expiredSubs as $sub) {
                $sub->update([
                    'status' => 'expired',
                ]);

                $restaurant = $sub->restaurant;
                if ($restaurant) {
                    if (!$restaurant->canGoOnline()) {
                        // No currently valid subscription (considering gaps) - deactivate immediately
                        $restaurant->update(['is_active' => false]);

                        if ($restaurant->owner) {
                            $restaurant->owner->notify(new \App\Notifications\SubscriptionFinalNotice($sub));
                        }

                        Log::channel('billing')->warning('RESTAURANT_OFFLINE_SUBSCRIPTION_EXPIRED', [
                            'restaurant_id' => $restaurant->id,
                            'restaurant_name' => $restaurant->name_en,
                            'subscription_id' => $sub->id,
                            'expired_at' => $sub->expires_at,
                        ]);

                        $this->info("Subscription expired, restaurant deactivated (Coverage Gap): {$restaurant->name_en}");
                    } else {
                        Log::channel('billing')->info('SUBSCRIPTION_EXPIRED_BUT_HAS_RENEWAL', [
                            'subscription_id' => $sub->id,
                            'restaurant_id' => $restaurant->id,
                        ]);
                        $this->info("Subscription expired but restaurant has seamless renewal: {$restaurant->name_en}");
                    }
                }
            }

            // 2b. Release B: reminders 3 and 7 days after the end, only while the restaurant has not renewed.
            foreach ([3 => 'reminder_3d_after_sent_at', 7 => 'reminder_7d_after_sent_at'] as $daysAfter => $column) {
                $lapsed = Subscription::where('status', 'expired')
                    ->where('expires_at', '<=', $now->copy()->subDays($daysAfter))
                    ->where('expires_at', '>', $now->copy()->subDays($daysAfter + 5))
                    ->whereNull($column)
                    ->with('restaurant.owner')
                    ->get();

                foreach ($lapsed as $sub) {
                    $restaurant = $sub->restaurant;
                    // Stamp first so the reminder can never be sent twice.
                    $sub->update([$column => $now]);
                    if (!$restaurant || !$restaurant->owner || $restaurant->getCurrentSubscription() !== null) {
                        continue; // renewed in the meantime: no reminder
                    }
                    // Only the newest ended subscription of a restaurant is reminded.
                    $newer = Subscription::where('restaurant_id', $sub->restaurant_id)->where('expires_at', '>', $sub->expires_at)->exists();
                    if ($newer) {
                        continue;
                    }
                    $restaurant->owner->notify(new \App\Notifications\SubscriptionRenewReminder($sub, $daysAfter));
                    Log::channel('billing')->info('SUBSCRIPTION_RENEW_REMINDER_SENT', [
                        'restaurant_id' => $sub->restaurant_id,
                        'subscription_id' => $sub->id,
                        'days_after' => $daysAfter,
                    ]);
                }
            }

            // 3. Activation Logic: Check for restaurants that were offline but now have an active sub starting
            $inactiveRestaurants = Restaurant::where('is_active', false)
                ->whereNull('admin_note')
                ->get();

            foreach ($inactiveRestaurants as $restaurant) {
                if ($restaurant->canGoOnline()) {
                    $restaurant->update(['is_active' => true]);

                    Log::channel('billing')->info('RESTAURANT_ONLINES_SUBSCRIPTION_STARTED', [
                        'restaurant_id' => $restaurant->id,
                        'restaurant_name' => $restaurant->name_en,
                    ]);

                    $this->info("Subscription started, restaurant activated: {$restaurant->name_en}");
                }
            }

            Log::channel('queue')->info('SUBSCRIPTION_STATUS_UPDATE_COMPLETED', [
                'date' => now(),
                'processed_warnings' => $warningsSent,
                'processed_expiries' => $expiredSubs->count(),
                'processed_activations' => isset($inactiveRestaurants) ? $inactiveRestaurants->count() : 0,
            ]);
        });

        return Command::SUCCESS;
    }
}
