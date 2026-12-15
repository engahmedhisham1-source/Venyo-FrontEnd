<?php

namespace App\Jobs;

use App\Models\Reservation;
use App\Models\Restaurant;
use App\Notifications\OwnerOpenBookingsReminder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Release E1: at each restaurant's closing time, sends ONE grouped dashboard
 * notification about that business day's still-open (accepted) past bookings.
 * Uses the same closing-time rule as SendRestaurantReportsJob, so after-midnight
 * closing times belong to the date the restaurant opened.
 */
class SendClosingRemindersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function handle(): void
    {
        $now = now('Africa/Cairo');

        Restaurant::whereNotNull('opening_time')
            ->whereNotNull('closing_time')
            ->with('owner')
            ->chunkById(100, function ($restaurants) use ($now) {
                foreach ($restaurants as $restaurant) {
                    try {
                        $this->processRestaurant($restaurant, $now);
                    } catch (\Throwable $e) {
                        Log::channel('queue')->error('[SendClosingRemindersJob] failed', [
                            'restaurant_id' => $restaurant->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }

    private function processRestaurant(Restaurant $restaurant, $now): void
    {
        $businessDate = SendRestaurantReportsJob::justClosedBusinessDate($restaurant, $now);
        if (!$businessDate || !$restaurant->owner) {
            return;
        }

        $reservations = Reservation::where('restaurant_id', $restaurant->id)
            ->where('status', 'accepted')
            ->where('reservation_date', $businessDate)
            ->whereNull('closing_reminder_sent_at')
            ->whereRaw("CONCAT(reservation_date, ' ', reservation_time) <= ?", [$now->format('Y-m-d H:i:s')])
            ->get(['id']);

        if ($reservations->isEmpty()) {
            return;
        }

        $count = $reservations->count();
        $label = $count === 1 ? 'booking' : 'bookings';

        $restaurant->owner->notify(new OwnerOpenBookingsReminder(
            $restaurant,
            'closing',
            $count,
            "You have {$count} open {$label} from today. Please close " . ($count === 1 ? 'it' : 'them') . '.'
        ));

        Reservation::whereIn('id', $reservations->pluck('id'))
            ->update(['closing_reminder_sent_at' => now('Africa/Cairo')]);
    }
}
