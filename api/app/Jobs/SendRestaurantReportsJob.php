<?php

namespace App\Jobs;

use App\Models\Reservation;
use App\Models\Restaurant;
use App\Notifications\OwnerPeriodReport;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Release 3 (H11): the daily and weekly reports (Boss, 16 Oct).
 *
 * Runs every minute. For each restaurant it checks whether the restaurant's own CLOSING
 * TIME has just passed (a restaurant open 2 PM - 2 AM is checked at 2 AM):
 *  - DAILY report: every day, about the business day that just closed.
 *  - WEEKLY report: when the business day that just closed was a Saturday, about the
 *    7 days Sunday to Saturday.
 * Both carry all the numbers (reservations, guests, accepted, completed, no-shows, canceled
 * by who, rejected) and the list of accepted reservations that nobody closed.
 * A restaurant with no reservation at all in the period gets no report.
 * Each report is sent once (remembered in the cache).
 */
class SendRestaurantReportsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** If the scheduler missed a minute, still send within this many minutes after closing. */
    private const GRACE_MINUTES = 10;

    public function handle(): void
    {
        $now = now();

        Restaurant::whereNotNull('opening_time')
            ->whereNotNull('closing_time')
            ->with('owner')
            ->chunkById(100, function ($restaurants) use ($now) {
                foreach ($restaurants as $restaurant) {
                    try {
                        $this->processRestaurant($restaurant, $now);
                    } catch (\Throwable $e) {
                        Log::channel('queue')->error('[SendRestaurantReportsJob] failed', [
                            'restaurant_id' => $restaurant->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }

    private function processRestaurant(Restaurant $restaurant, Carbon $now): void
    {
        $businessDate = self::justClosedBusinessDate($restaurant, $now);
        if (!$businessDate || !$restaurant->owner) {
            return;
        }

        $day = Carbon::parse($businessDate);
        $this->sendReport($restaurant, 'daily', $day->copy(), $day->copy(), $now);

        if ($day->dayOfWeek === Carbon::SATURDAY) {
            $this->sendReport($restaurant, 'weekly', $day->copy()->subDays(6), $day->copy(), $now);
        }
    }

    /**
     * The date (Y-m-d) of the business day whose closing time passed within the last
     * GRACE_MINUTES minutes, or null. A day that closes after midnight belongs to the
     * date it opened on (2 PM - 2 AM on 7 Nov closes at 2 AM on 8 Nov: business date 7 Nov).
     */
    public static function justClosedBusinessDate(Restaurant $restaurant, Carbon $now): ?string
    {
        $opening = substr((string) $restaurant->opening_time, 0, 5);
        $closing = substr((string) $restaurant->closing_time, 0, 5);
        $overnight = $closing <= $opening;

        foreach ([$now->copy()->toDateString(), $now->copy()->subDay()->toDateString()] as $date) {
            $closeAt = Carbon::parse($date . ' ' . $closing . ':00', $now->getTimezone());
            if ($overnight) {
                $closeAt->addDay();
            }
            $minutesSince = $closeAt->diffInMinutes($now, false);
            if ($minutesSince >= 0 && $minutesSince < self::GRACE_MINUTES) {
                return $date;
            }
        }

        return null;
    }

    private function sendReport(Restaurant $restaurant, string $period, Carbon $from, Carbon $to, Carbon $now): void
    {
        $reservations = Reservation::submitted()
            ->where('restaurant_id', $restaurant->id)
            ->whereBetween('reservation_date', [$from->toDateString(), $to->toDateString()])
            ->with('user')
            ->get();

        if ($reservations->isEmpty()) {
            return;
        }

        // Never send the same report twice.
        $key = "restaurant-report:{$period}:{$restaurant->id}:{$to->toDateString()}";
        if (!Cache::add($key, 1, now()->addDays(3))) {
            return;
        }

        $stats = self::buildStats($reservations);

        $open = $reservations
            ->filter(function ($r) use ($now) {
                return $r->status === 'accepted'
                    && Carbon::parse($r->reservation_date->format('Y-m-d') . ' ' . $r->reservation_time, $now->getTimezone())->isBefore($now);
            })
            ->sortBy(fn ($r) => $r->reservation_date->format('Y-m-d') . ' ' . $r->reservation_time)
            ->values();

        $examples = $open->take(5)->map(function ($r) {
            $when = Carbon::parse($r->reservation_date->format('Y-m-d') . ' ' . $r->reservation_time)->format('j M, g:i A');
            return ($r->user->name ?? 'Guest') . ' - ' . $when;
        })->all();

        $restaurant->owner->notify(new OwnerPeriodReport(
            $restaurant,
            $period,
            self::title($period, $from, $to),
            $stats,
            $open->count(),
            $examples
        ));
    }

    /** All numbers of a period. Pure function of the reservations, so it can be tested alone. */
    public static function buildStats($reservations): array
    {
        $count = fn (string $status) => $reservations->where('status', $status)->count();
        $canceled = $reservations->where('status', 'canceled');

        return [
            'total' => $reservations->count(),
            'guests' => (int) $reservations->whereIn('status', ['accepted', 'completed'])->sum('guests_count'),
            'accepted' => $count('accepted'),
            'completed' => $count('completed'),
            'no_show' => $count('no_show'),
            'rejected' => $count('rejected'),
            'pending' => $count('pending'),
            'canceled' => $canceled->count(),
            'canceled_by_diner' => $canceled->where('canceled_by', 'diner')->count(),
            'canceled_by_restaurant' => $canceled->where('canceled_by', 'restaurant')->count(),
            'canceled_by_system' => $canceled->where('canceled_by', 'system')->count(),
            'canceled_unknown' => $canceled->filter(fn ($r) => empty($r->canceled_by))->count(),
        ];
    }

    /** "Daily Report: 7th of November 2026" / "Weekly Report: 1st-7th of November 2026". */
    public static function title(string $period, Carbon $from, Carbon $to): string
    {
        if ($period === 'daily') {
            return 'Daily Report: ' . $to->format('jS \o\f F Y');
        }

        if ($from->format('Y-m') === $to->format('Y-m')) {
            $range = $from->format('jS') . '-' . $to->format('jS \o\f F Y');
        } elseif ($from->format('Y') === $to->format('Y')) {
            $range = $from->format('jS \o\f F') . '-' . $to->format('jS \o\f F Y');
        } else {
            $range = $from->format('jS \o\f F Y') . '-' . $to->format('jS \o\f F Y');
        }

        return 'Weekly Report: ' . $range;
    }
}
