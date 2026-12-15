<?php

namespace App\Jobs;

use App\Models\Reservation;
use App\Notifications\OwnerReservationStatusDue;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Release E1 (replaces the old 1h/3h reminders):
 * 1.5 hours after the booking time, sends the first dashboard reminder for
 * accepted bookings that are still open. Sent once (status_reminder_1_sent_at).
 * Closing-hour and next-day reminders are separate jobs.
 */
class SendReservationStatusRemindersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    private const DELAY_MINUTES = 90;
    private const MAX_LATE_MINUTES = 12 * 60;

    public function handle(): void
    {
        $now = now('Africa/Cairo');

        $reservations = Reservation::where('status', 'accepted')
            ->whereNull('status_reminder_1_sent_at')
            ->whereBetween('reservation_date', [
                $now->copy()->subDays(2)->toDateString(),
                $now->toDateString(),
            ])
            ->with(['user', 'restaurant.owner'])
            ->get();

        foreach ($reservations as $reservation) {
            $at = Carbon::parse(
                $reservation->reservation_date->format('Y-m-d') . ' ' . $reservation->reservation_time,
                'Africa/Cairo'
            );
            $minutesSince = $at->diffInMinutes($now, false);

            if ($minutesSince < self::DELAY_MINUTES || $minutesSince > self::MAX_LATE_MINUTES) {
                continue;
            }

            $owner = $reservation->restaurant?->owner;
            if (!$owner) {
                continue;
            }

            try {
                $owner->notify(new OwnerReservationStatusDue($reservation, self::DELAY_MINUTES));
                $reservation->forceFill(['status_reminder_1_sent_at' => now('Africa/Cairo')])->save();
            } catch (\Throwable $e) {
                Log::channel('queue')->error('[SendReservationStatusRemindersJob] failed', [
                    'reservation_id' => $reservation->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
