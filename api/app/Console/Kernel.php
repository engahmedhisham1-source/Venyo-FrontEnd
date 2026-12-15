<?php

namespace App\Console;

use App\Jobs\AutoCancelPendingReservationsJob;
use App\Jobs\AutoCompleteReservationsJob;
use App\Jobs\SendClosingRemindersJob;
use App\Jobs\SendNextDayOpenBookingsReminderJob;
use App\Jobs\SendReservationStatusRemindersJob;
use App\Jobs\SendRestaurantReportsJob;
use App\Jobs\CleanupExpiredLocksJob;
use App\Jobs\SendCustomerReservationRemindersJob;
use App\Jobs\SendOwnerReservationRemindersJob;
use App\Jobs\SendReviewRequestsJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // update subscription status every minute
        $schedule->command('subscriptions:update-status')->everyMinute();
        // Release B: campaigns (start due ones, send e-mails in small batches, 9 AM - 6 PM Cairo)
        $schedule->command('campaigns:send')->everyMinute()->withoutOverlapping();
        // Release B: retry restaurant payouts that failed, and e-mail Venyo about unpaid ones
        $schedule->command('payouts:retry')->everyTenMinutes()->withoutOverlapping();
        // Release C: weekly payouts. Closes the week every Thursday at 12:00 PM and sends at 1:00 PM (Cairo).
        $schedule->command('payouts:weekly')->everyMinute()->withoutOverlapping();
        // update promotion status every minute
        $schedule->command('promotions:update-status')->everyMinute();
        // Owner 1-hour reminders (Check every minute, dispatched to queue)
        $schedule->job(new SendOwnerReservationRemindersJob())
            ->everyMinute()
            ->name('owner-reservation-reminders')
            ->withoutOverlapping();

        // Guest 1-hour reminders
        $schedule->job(new SendCustomerReservationRemindersJob())
            ->everyMinute()
            ->name('customer-reservation-reminders')
            ->withoutOverlapping();

        // "How was it?" review requests, 1.5 hours after the reservation time
        $schedule->job(new SendReviewRequestsJob())
            ->everyFiveMinutes()
            ->name('review-requests')
            ->withoutOverlapping();

        // Auto-cancel unanswered requests: checked EVERY minute so the restaurant gets its
        // full 10 minutes (counted from when the request reached it) and no more than ~1 extra.
        $schedule->job(new AutoCancelPendingReservationsJob())
            ->everyMinute()
            ->name('auto-cancel-reservations')
            ->withoutOverlapping();

        // Release E1: 1.5-hour reminder to close accepted bookings (dashboard only).
        $schedule->job(new SendReservationStatusRemindersJob())
            ->everyMinute()
            ->name('reservation-status-reminders')
            ->withoutOverlapping();

        // Release E1: closing-hour grouped reminder for that business day's open bookings.
        $schedule->job(new SendClosingRemindersJob())
            ->everyMinute()
            ->name('closing-reminders')
            ->withoutOverlapping();

        // Release E1: 4:00 PM next-day grouped reminder for yesterday's open bookings.
        $schedule->job(new SendNextDayOpenBookingsReminderJob())
            ->everyMinute()
            ->name('next-day-open-bookings-reminder')
            ->withoutOverlapping();

        // Release E1: auto-complete accepted bookings 48 hours after their time.
        $schedule->job(new AutoCompleteReservationsJob())
            ->everyMinute()
            ->name('auto-complete-reservations')
            ->withoutOverlapping();

        // Release 3 (H11): daily and weekly reports, sent at each restaurant's own closing time.
        $schedule->job(new SendRestaurantReportsJob())
            ->everyMinute()
            ->name('restaurant-reports')
            ->withoutOverlapping();

        // Cleanup expired locks (Check every minute, dispatched to queue)
        $schedule->job(new CleanupExpiredLocksJob())
            ->everyMinute()
            ->name('cleanup-expired-locks')
            ->withoutOverlapping();

        // Monitor Failed Jobs (Run every 30 seconds)
        // This command runs the check, sleeps for 30s, and runs it again.
        $schedule->command('monitor:failed-jobs')
            ->everyMinute()
            ->runInBackground();

        // Clean up old activity logs (weekly)
        $schedule->command('activitylog:clean')
            ->weekly()
            ->name('clean-activity-logs');

        // Release A (CRM): confirmation e-mails to imported contacts, a small batch per minute,
        // only between 9 AM and 6 PM Cairo time (the command checks the time itself).
        $schedule->command('crm:send-confirmations')
            ->everyMinute()
            ->name('crm-send-confirmations')
            ->withoutOverlapping();

        // Reconcile stuck pending payments hourly
        $schedule->command('payment:reconcile')
            ->hourly()
            ->name('payment-reconciliation')
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}

