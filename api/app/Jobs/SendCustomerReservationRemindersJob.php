<?php

namespace App\Jobs;

use App\Models\Reservation;
use App\Notifications\CustomerReservationReminder;
use App\Services\LoggingService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Emails the guest about an hour before their table.
 *
 * Runs every minute; each reservation is stamped once so a guest can never
 * receive the reminder twice.
 */
class SendCustomerReservationRemindersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 60;

    public function handle(): void
    {
        $jobName = 'SendCustomerReservationRemindersJob';
        $traceId = LoggingService::getTraceId();
        $now = now();

        $reservations = Reservation::where('status', 'accepted')
            ->where('reservation_date', $now->toDateString())
            ->whereNull('customer_reminder_sent_at')
            ->with(['user', 'restaurant'])
            ->get()
            ->filter(function ($reservation) use ($now) {
                $at = Carbon::parse(
                    $reservation->reservation_date->format('Y-m-d') . ' ' . $reservation->reservation_time
                );
                $minutesUntil = $now->diffInMinutes($at, false);

                // The window is 60 minutes wide so a minute of scheduler drift
                // never skips a booking entirely.
                return $minutesUntil > 0 && $minutesUntil <= 60;
            });

        $sent = 0;

        foreach ($reservations as $reservation) {
            if (!$reservation->user) {
                continue;
            }

            try {
                $reservation->user->notify(new CustomerReservationReminder($reservation));
                $reservation->update(['customer_reminder_sent_at' => now()]);
                $sent++;
            } catch (\Throwable $e) {
                Log::channel('queue')->error("[{$jobName}] Failed to send reminder", [
                    'reservation_id' => $reservation->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($sent > 0) {
            Log::channel('queue')->info("[{$jobName}] Sent {$sent} customer reminder(s)", [
                'trace_id' => $traceId,
            ]);
        }
    }
}
