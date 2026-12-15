<?php

namespace App\Jobs;

use App\Models\Reservation;
use App\Notifications\ReviewRequest;
use App\Services\LoggingService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Asks the guest for a review a couple of hours after their table time —
 * late enough that they have finished, early enough that they remember it.
 *
 * Skips anyone who already reviewed that visit, and stamps each reservation
 * so the request only ever goes out once.
 */
class SendReviewRequestsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 60;

    /** Minutes after the reservation time before we ask (Boss, 16 Oct: 1.5 hours). */
    private const DELAY_MINUTES = 90;

    public function handle(): void
    {
        $jobName = 'SendReviewRequestsJob';
        $traceId = LoggingService::getTraceId();
        $now = now();

        // Release E1 (B172): only completed bookings get a review request. Never no-show or canceled.
        $reservations = Reservation::where('status', 'completed')
            ->whereNull('review_request_sent_at')
            ->whereBetween('reservation_date', [
                $now->copy()->subDay()->toDateString(),
                $now->toDateString(),
            ])
            ->with(['user', 'restaurant', 'review'])
            ->get()
            ->filter(function ($reservation) use ($now) {
                // Already told us how it went — do not nag.
                if ($reservation->review) {
                    return false;
                }

                $at = Carbon::parse(
                    $reservation->reservation_date->format('Y-m-d') . ' ' . $reservation->reservation_time
                );
                $minutesSince = $at->diffInMinutes($now, false);

                // Between 90 minutes and 8 hours after the table: anything older was
                // most likely missed while the scheduler was down, and a review
                // request days later is just noise.
                return $minutesSince >= self::DELAY_MINUTES && $minutesSince <= 8 * 60;
            });

        $sent = 0;

        foreach ($reservations as $reservation) {
            if (!$reservation->user) {
                continue;
            }

            try {
                $reservation->user->notify(new ReviewRequest($reservation));
                $reservation->update(['review_request_sent_at' => now()]);
                $sent++;
            } catch (\Throwable $e) {
                Log::channel('queue')->error("[{$jobName}] Failed to send review request", [
                    'reservation_id' => $reservation->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($sent > 0) {
            Log::channel('queue')->info("[{$jobName}] Sent {$sent} review request(s)", [
                'trace_id' => $traceId,
            ]);
        }
    }
}
