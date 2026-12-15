<?php

namespace App\Jobs;

use App\Models\Reservation;
use App\Notifications\OwnerReservationAutoCompleted;
use App\Services\LoyaltyService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Release E1: a booking still "accepted" 48 hours after its time is marked Completed.
 * Points are awarded once (LoyaltyService is idempotent), and the restaurant gets a
 * dashboard notice so it knows the system closed the booking.
 */
class AutoCompleteReservationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function handle(): void
    {
        $now = now('Africa/Cairo');
        $cutoff = $now->copy()->subHours(48)->format('Y-m-d H:i:s');

        $reservations = Reservation::where('status', 'accepted')
            ->whereNull('auto_completed_at')
            ->whereRaw("CONCAT(reservation_date, ' ', reservation_time) <= ?", [$cutoff])
            ->with(['user', 'restaurant.owner'])
            ->get();

        foreach ($reservations as $reservation) {
            try {
                $changed = $reservation->transitionStatus(['accepted'], 'completed', [
                    'completed_at' => now('Africa/Cairo'),
                    'auto_completed_at' => now('Africa/Cairo'),
                ]);
                if (!$changed) {
                    continue;
                }

                $fresh = $reservation->fresh(['user', 'restaurant.owner']);
                app(LoyaltyService::class)->rewardCompletedBooking($fresh);

                $owner = $fresh->restaurant?->owner;
                if ($owner) {
                    $owner->notify(new OwnerReservationAutoCompleted($fresh));
                }
            } catch (\Throwable $e) {
                Log::channel('queue')->error('[AutoCompleteReservationsJob] failed', [
                    'reservation_id' => $reservation->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
