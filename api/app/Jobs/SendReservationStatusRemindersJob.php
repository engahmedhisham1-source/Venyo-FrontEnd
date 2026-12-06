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
 * Release 3 (H11): reminds the restaurant to close accepted reservations.
 *
 * Runs every minute. For every reservation still "accepted":
 *   - 1 hour after the reservation time  -> first reminder
 *   - 3 hours after the reservation time -> second reminder
 * Each reminder is sent once (status_reminder_1/2_sent_at). A reservation the
 * restaurant already closed (Complete / No-show / Cancel) is no longer "accepted",
 * so it never gets a reminder. If the scheduler was down, a reminder that is more
 * than 12 hours late is skipped (the 12 AM summary covers it).
 */
class SendReservationStatusRemindersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function handle(): void
    {
        $now = now();

        $reservations = Reservation::where('status', 'accepted')
            ->whereBetween('reservation_date', [
                $now->copy()->subDay()->toDateString(),
                $now->toDateString(),
            ])
            ->where(function ($q) {
                $q->whereNull('status_reminder_1_sent_at')
                    ->orWhereNull('status_reminder_2_sent_at');
            })
            ->with(['user', 'restaurant.owner'])
            ->get();

        foreach ($reservations as $reservation) {
            $at = Carbon::parse($reservation->reservation_date->format('Y-m-d') . ' ' . $reservation->reservation_time);
            $minutesSince = $at->diffInMinutes($now, false);

            if ($minutesSince < 60 || $minutesSince > 12 * 60) {
                continue;
            }

            $owner = $reservation->restaurant?->owner;
            if (!$owner) {
                continue;
            }

            // Which reminder is due? The 3-hour one wins if both are due.
            $stage = null;
            if ($minutesSince >= 180 && !$reservation->status_reminder_2_sent_at) {
                $stage = 2;
            } elseif ($minutesSince < 180 && !$reservation->status_reminder_1_sent_at) {
                $stage = 1;
            }
            if ($stage === null) {
                continue;
            }

            try {
                $owner->notify(new OwnerReservationStatusDue($reservation, $stage === 1 ? 1 : 3));

                $update = ['status_reminder_' . $stage . '_sent_at' => now()];
                if ($stage === 2) {
                    $update['status_reminder_1_sent_at'] = $reservation->status_reminder_1_sent_at ?? now();
                }
                $reservation->forceFill($update)->save();
            } catch (\Throwable $e) {
                Log::channel('queue')->error('[SendReservationStatusRemindersJob] failed', [
                    'reservation_id' => $reservation->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
