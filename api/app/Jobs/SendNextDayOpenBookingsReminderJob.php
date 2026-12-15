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
 * Release E1: at 4:00 PM (Africa/Cairo), sends ONE grouped dashboard notification
 * per restaurant about still-accepted bookings from yesterday's business day.
 */
class SendNextDayOpenBookingsReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function handle(): void
    {
        $now = now('Africa/Cairo');

        // Run at 16:00, with a 10-minute grace if the scheduler missed a minute.
        if ((int) $now->format('G') !== 16 || (int) $now->format('i') >= 10) {
            return;
        }

        $yesterday = $now->copy()->subDay()->toDateString();

        $reservations = Reservation::where('status', 'accepted')
            ->where('reservation_date', $yesterday)
            ->whereNull('next_day_reminder_sent_at')
            ->get(['id', 'restaurant_id']);

        if ($reservations->isEmpty()) {
            return;
        }

        foreach ($reservations->groupBy('restaurant_id') as $restaurantId => $group) {
            try {
                $restaurant = Restaurant::with('owner')->find($restaurantId);
                if (!$restaurant || !$restaurant->owner) {
                    continue;
                }

                $count = $group->count();
                $restaurant->owner->notify(new OwnerOpenBookingsReminder(
                    $restaurant,
                    'next_day',
                    $count,
                    "Yesterday you had {$count} open bookings. Close them in 5 seconds."
                ));

                Reservation::whereIn('id', $group->pluck('id'))
                    ->update(['next_day_reminder_sent_at' => now('Africa/Cairo')]);
            } catch (\Throwable $e) {
                Log::channel('queue')->error('[SendNextDayOpenBookingsReminderJob] failed', [
                    'restaurant_id' => $restaurantId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
