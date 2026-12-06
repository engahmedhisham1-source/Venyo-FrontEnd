<?php

namespace App\Console\Commands;

use App\Models\Restaurant;
use App\Models\RestaurantPromotion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UpdatePromotionStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'promotions:update-status';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Activate new promotions and deactivate expired ones';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $today = now()->toDateString();
        $this->info("Checking promotions for: $today");

        Log::channel('queue')->info('PROMOTION_STATUS_UPDATE_START', [
            'date' => $today,
        ]);

        DB::transaction(function () use ($today) {
            // 1. Expire ACTIVE promotions past end_date
            $expiredCount = RestaurantPromotion::where('status', 'active')
                ->where('end_date', '<', $today)
                ->update(['status' => 'expired']);
            $this->info("Expired $expiredCount active promotions (past end_date)");

            // 2. Activate PENDING promotions (NOT pending_payment - those need payment first)
            // Only activate if start_date <= today AND end_date >= today
            $activatedCount = RestaurantPromotion::where('status', 'pending')
                ->where('start_date', '<=', $today)
                ->where('end_date', '>=', $today)
                ->update(['status' => 'active']);
            $this->info("Activated $activatedCount pending promotions");

            // 3. Expire PENDING promotions that never got activated (end_date already passed)
            $missedCount = RestaurantPromotion::where('status', 'pending')
                ->where('end_date', '<', $today)
                ->update(['status' => 'expired']);
            $this->info("Expired $missedCount missed pending promotions");

            // 4. Expire PENDING_PAYMENT older than 7 days (abandoned)
            $abandonedCount = RestaurantPromotion::where('status', 'pending_payment')
                ->where('created_at', '<', now()->subDays(7))
                ->update(['status' => 'expired']);
            $this->info("Expired $abandonedCount abandoned pending_payment promotions");

            // NOTE: We do NOT touch: suspended, paused, canceled, rejected
            // These are manually controlled statuses

            Log::channel('queue')->info('PROMOTION_STATUS_UPDATE_COMPLETE', [
                'date' => $today,
                'expired' => $expiredCount,
                'activated' => $activatedCount,
                'missed' => $missedCount,
                'abandoned' => $abandonedCount,
            ]);
        });

        $this->info('Promotion status update complete.');
    }
}
