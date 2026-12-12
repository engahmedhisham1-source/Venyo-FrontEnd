<?php

namespace App\Services;

use App\Models\GuestImport;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Models\RestaurantGuest;
use App\Models\SavedAudience;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Release A (CRM): everything about "guests" of one restaurant.
 *
 * Rules (decided with Boss):
 *  - A visit counts ONLY when the restaurant pressed Complete on the reservation.
 *  - Total visits  = visits before Venyo (entered by the manager) + completed visits through Venyo.
 *  - Total spent   = before Venyo + all pre-order totals of completed reservations + manager adjustment,
 *                    never below zero.
 *  - Labels        : the ladder of B91 (Release C2): 1 visit New (First-timer), 2 Returning, 3-4 Regular,
 *                    5+ VIP (see RETURNING_AT, REGULAR_AT, VIP_AT); Inactive = last visit more than
 *                    30 days ago; High Spender = total spent >= the restaurant's own amount;
 *                    Birthday = birthday in the current month.
 *  - The diner's email is never returned by this class to the restaurant.
 */
class CrmService
{
    public const INACTIVE_DAYS = 30;

    /** Release C2: the guest ladder of B91. Visits needed to reach each step. */
    public const RETURNING_AT = 2;
    public const REGULAR_AT = 3;
    public const VIP_AT = 5;
    public const FLAG_LIMIT = 100;          // flagged imported contacts before imports/campaigns pause
    public const MAX_IMPORT_ROWS = 500;     // rows accepted from one file

    public const LABELS = ['new', 'returning', 'regular', 'vip', 'inactive', 'high_spender', 'birthday'];

    public const TABS = [
        'all'           => [],
        'new'           => ['labels' => ['new']],
        'returning'     => ['labels' => ['returning']],
        'regular'       => ['labels' => ['regular']],
        'vip'           => ['labels' => ['vip']],
        'inactive'      => ['labels' => ['inactive']],
        'birthday'      => ['labels' => ['birthday']],
        'high_spenders' => ['labels' => ['high_spender']],
    ];

    public const IMPORT_CONSENT_TEXT =
        'These people have dealt with my restaurant and I have the right to contact them.';

    public function today(): Carbon
    {
        return Carbon::now('Africa/Cairo')->startOfDay();
    }

    /* ------------------------------------------------------------------ */
    /*  Reading guests                                                     */
    /* ------------------------------------------------------------------ */

    /**
     * Every visible guest of the restaurant with the figures worked out:
     * total_visits, total_spent, last_visit, preorder_count, avg_party,
     * avg_rating, eff_birth_day, eff_birth_month, has_spend.
     */
    public function guestQuery(Restaurant $restaurant): Builder
    {
        $done = "FROM reservations r WHERE r.restaurant_id = g.restaurant_id AND r.user_id = g.user_id AND r.status = 'completed'";

        $level1 = DB::table('restaurant_guests as g')
            ->where('g.restaurant_id', $restaurant->id)
            ->where(function ($q) {
                // Contacts who said "I never dined there" (or whose address failed) are removed from view.
                $q->whereNull('g.import_status')->orWhereNotIn('g.import_status', ['never_dined', 'bounced']);
            })
            ->select('g.*')
            ->selectRaw("(SELECT COUNT(*) $done) AS venyo_visits")
            ->selectRaw("(SELECT MAX(r.reservation_date) $done) AS venyo_last")
            ->selectRaw("(SELECT COALESCE(SUM(o.total), 0) FROM orders o JOIN reservations r ON r.id = o.reservation_id
                          WHERE r.restaurant_id = g.restaurant_id AND r.user_id = g.user_id AND r.status = 'completed') AS venyo_spent")
            ->selectRaw("(SELECT COUNT(*) $done AND EXISTS (SELECT 1 FROM orders o2 WHERE o2.reservation_id = r.id)) AS preorder_count")
            ->selectRaw("(SELECT AVG(r.guests_count) $done) AS avg_party")
            ->selectRaw("(SELECT AVG(rv.rating) FROM reviews rv WHERE rv.user_id = g.user_id AND rv.restaurant_id = g.restaurant_id) AS avg_rating")
            ->selectRaw("COALESCE((SELECT u.birth_month FROM users u WHERE u.id = g.user_id), g.birth_month) AS eff_birth_month")
            ->selectRaw("COALESCE((SELECT u.birth_day FROM users u WHERE u.id = g.user_id), g.birth_day) AS eff_birth_day");

        $level2 = DB::query()->fromSub($level1, 'a')
            ->selectRaw('a.*')
            ->selectRaw('(a.prior_visits + a.venyo_visits) AS total_visits')
            ->selectRaw('GREATEST(0, a.prior_spent + a.venyo_spent + a.spend_adjustment) AS total_spent')
            ->selectRaw('CASE WHEN a.prior_last_visit IS NULL THEN a.venyo_last
                              WHEN a.venyo_last IS NULL THEN a.prior_last_visit
                              ELSE GREATEST(a.prior_last_visit, a.venyo_last) END AS last_visit')
            ->selectRaw('(a.prior_spent > 0 OR a.venyo_spent > 0 OR a.spend_adjustment <> 0) AS has_spend');

        return DB::query()->fromSub($level2, 'g')->select('g.*');
    }

    /**
     * Narrow a guestQuery() by a set of conditions (used by the tabs and by saved audiences).
     * All kinds of condition are combined with AND; several labels are combined with OR.
     */
    public function applyConditions(Builder $q, array $c, Restaurant $restaurant): Builder
    {
        $c = $this->sanitizeConditions($c);
        $cutoff = $this->today()->subDays(self::INACTIVE_DAYS)->toDateString();
        $month = (int) $this->today()->format('n');
        $amount = (float) $restaurant->high_spender_amount;

        if (!empty($c['labels'])) {
            $q->where(function ($w) use ($c, $cutoff, $month, $amount) {
                foreach ($c['labels'] as $label) {
                    switch ($label) {
                        case 'new':
                            $w->orWhereRaw('g.total_visits = 1');
                            break;
                        case 'returning':
                            $w->orWhereRaw('(g.total_visits >= ? AND g.total_visits < ?)', [self::RETURNING_AT, self::REGULAR_AT]);
                            break;
                        case 'regular':
                            $w->orWhereRaw('(g.total_visits >= ? AND g.total_visits < ?)', [self::REGULAR_AT, self::VIP_AT]);
                            break;
                        case 'vip':
                            $w->orWhereRaw('g.total_visits >= ?', [self::VIP_AT]);
                            break;
                        case 'inactive':
                            $w->orWhereRaw('(g.total_visits >= 1 AND g.last_visit IS NOT NULL AND g.last_visit < ?)', [$cutoff]);
                            break;
                        case 'high_spender':
                            if ($amount > 0) {
                                $w->orWhereRaw('g.total_spent >= CAST(? AS DECIMAL(14,2))', [$amount]);
                            }
                            break;
                        case 'birthday':
                            $w->orWhereRaw('g.eff_birth_month = ?', [$month]);
                            break;
                    }
                }
            });
        }

        if (isset($c['last_visit_more_than_days'])) {
            $q->whereRaw('g.last_visit IS NOT NULL AND g.last_visit < ?', [$this->today()->subDays($c['last_visit_more_than_days'])->toDateString()]);
        }
        if (isset($c['last_visit_less_than_days'])) {
            $q->whereRaw('g.last_visit IS NOT NULL AND g.last_visit >= ?', [$this->today()->subDays($c['last_visit_less_than_days'])->toDateString()]);
        }
        if (isset($c['visits_min'])) {
            $q->whereRaw('g.total_visits >= ?', [$c['visits_min']]);
        }
        if (isset($c['visits_max'])) {
            $q->whereRaw('g.total_visits <= ?', [$c['visits_max']]);
        }
        // Total spent: people with no spend record at all are left out when this is used.
        if (isset($c['spent_min'])) {
            $q->whereRaw('g.has_spend = 1 AND g.total_spent >= CAST(? AS DECIMAL(14,2))', [$c['spent_min']]);
        }
        if (isset($c['spent_max'])) {
            $q->whereRaw('g.has_spend = 1 AND g.total_spent <= CAST(? AS DECIMAL(14,2))', [$c['spent_max']]);
        }
        if (isset($c['birthday_month'])) {
            $m = $c['birthday_month'] === 'current' ? $month : (int) $c['birthday_month'];
            $q->whereRaw('g.eff_birth_month = ?', [$m]);
        }
        if (isset($c['preorders_min'])) {
            $q->whereRaw('g.preorder_count >= ?', [$c['preorders_min']]);
        }
        if (isset($c['party_size_min'])) {
            $q->whereRaw('g.avg_party IS NOT NULL AND g.avg_party >= CAST(? AS DECIMAL(10,2))', [$c['party_size_min']]);
        }
        if (isset($c['rating_min'])) {
            $q->whereRaw('g.avg_rating IS NOT NULL AND g.avg_rating >= CAST(? AS DECIMAL(10,2))', [$c['rating_min']]);
        }

        return $q;
    }

    /** Keep only the conditions we know, cast to the right type. Unknown keys are dropped. */
    public function sanitizeConditions(array $c): array
    {
        $out = [];

        if (!empty($c['labels']) && is_array($c['labels'])) {
            $labels = array_values(array_intersect(self::LABELS, array_map('strval', $c['labels'])));
            if ($labels) {
                $out['labels'] = $labels;
            }
        }
        foreach (['last_visit_more_than_days', 'last_visit_less_than_days', 'visits_min', 'visits_max', 'preorders_min'] as $k) {
            if (isset($c[$k]) && $c[$k] !== '' && is_numeric($c[$k]) && $c[$k] >= 0) {
                $out[$k] = (int) $c[$k];
            }
        }
        foreach (['spent_min', 'spent_max', 'party_size_min', 'rating_min'] as $k) {
            if (isset($c[$k]) && $c[$k] !== '' && is_numeric($c[$k]) && $c[$k] >= 0) {
                $out[$k] = (float) $c[$k];
            }
        }
        if (isset($c['rating_min'])) {
            $out['rating_min'] = min(5, (float) $c['rating_min']);
        }
        if (isset($c['birthday_month']) && $c['birthday_month'] !== '' && $c['birthday_month'] !== null) {
            if ($c['birthday_month'] === 'current') {
                $out['birthday_month'] = 'current';
            } elseif (is_numeric($c['birthday_month']) && $c['birthday_month'] >= 1 && $c['birthday_month'] <= 12) {
                $out['birthday_month'] = (int) $c['birthday_month'];
            }
        }

        return $out;
    }

    /** The labels of one guest row (from guestQuery). */
    public function labelsFor(object $row, Restaurant $restaurant): array
    {
        $labels = [];
        $visits = (int) $row->total_visits;

        if ($visits === 1) {
            $labels[] = 'new';
        } elseif ($visits >= self::RETURNING_AT && $visits < self::REGULAR_AT) {
            $labels[] = 'returning';
        } elseif ($visits >= self::REGULAR_AT && $visits < self::VIP_AT) {
            $labels[] = 'regular';
        } elseif ($visits >= self::VIP_AT) {
            $labels[] = 'vip';
        }

        if ($visits >= 1 && $row->last_visit && $row->last_visit < $this->today()->subDays(self::INACTIVE_DAYS)->toDateString()) {
            $labels[] = 'inactive';
        }
        $amount = (float) $restaurant->high_spender_amount;
        if ($amount > 0 && (float) $row->total_spent >= $amount) {
            $labels[] = 'high_spender';
        }
        if ($row->eff_birth_month && (int) $row->eff_birth_month === (int) $this->today()->format('n')) {
            $labels[] = 'birthday';
        }

        return $labels;
    }

    /**
     * Release B: how many visits this Venyo user has at the restaurant
     * (visits before Venyo that the restaurant entered + visits completed through Venyo).
     */
    public function visitsOfUser(Restaurant $restaurant, int $userId): int
    {
        $email = strtolower((string) DB::table('users')->where('id', $userId)->whereNotNull('email_verified_at')->value('email'));

        $prior = (int) DB::table('restaurant_guests')
            ->where('restaurant_id', $restaurant->id)
            ->where(function ($q) use ($userId, $email) {
                $q->where('user_id', $userId);
                if ($email !== '') {
                    $q->orWhere(fn($e) => $e->whereNull('user_id')->whereRaw('LOWER(email) = ?', [$email]));
                }
            })
            ->where(function ($q) {
                $q->whereNull('import_status')->orWhereNotIn('import_status', ['never_dined', 'bounced']);
            })
            ->max('prior_visits');

        $venyo = (int) DB::table('reservations')
            ->where('restaurant_id', $restaurant->id)
            ->where('user_id', $userId)
            ->where('status', 'completed')
            ->count();

        return $prior + $venyo;
    }

    /** Regular (3 or 4 visits) or VIP (5 or more) at this restaurant (B91). */
    public function isRegularOrVip(Restaurant $restaurant, int $userId): bool
    {
        return $this->visitsOfUser($restaurant, $userId) >= self::REGULAR_AT;
    }

    /** 'regular', 'vip' or null: the gold badge the host sees next to a reservation. */
    public function loyaltyBadge(Restaurant $restaurant, int $userId): ?string
    {
        $visits = $this->visitsOfUser($restaurant, $userId);
        return $visits >= self::VIP_AT ? 'vip' : ($visits >= self::REGULAR_AT ? 'regular' : null);
    }

    /**
     * Release C2: the diner's step on the ladder for the deposit (B162, Loyalty Final V3 E1).
     * Counted from COMPLETED visits, like the CRM labels: no visit yet or 1 visit = First-timer,
     * 2 = Returning, 3 to 4 = Regular, 5 or more = VIP. A guest the manager promoted by editing
     * his visits before Venyo (prior_visits) gets the deposit of his new step.
     */
    public static function statusForVisits(int $visits): string
    {
        if ($visits >= self::VIP_AT) {
            return 'vip';
        }
        if ($visits >= self::REGULAR_AT) {
            return 'regular';
        }
        if ($visits >= self::RETURNING_AT) {
            return 'returning';
        }

        return 'first_timer';
    }

    public function statusOfUser(Restaurant $restaurant, ?int $userId): string
    {
        return $userId ? self::statusForVisits($this->visitsOfUser($restaurant, $userId)) : 'first_timer';
    }

    /** One list row for the restaurant's screen. No email on purpose. */
    public function listRow(object $row, Restaurant $restaurant): array
    {
        return [
            'id'            => app(HashidService::class)->encode((int) $row->id),
            'name'          => $row->name,
            'phone'         => $row->phone,
            'last_visit'    => $row->last_visit,
            'total_visits'  => (int) $row->total_visits,
            'total_spent'   => round((float) $row->total_spent, 2),
            'labels'        => $this->labelsFor($row, $restaurant),
            'marketing'     => $this->marketingText($row),
        ];
    }

    public function marketingText(object $row): string
    {
        if ($row->marketing_status === 'unsubscribed') {
            return 'Unsubscribed';
        }
        if ($row->marketing_status === 'subscribed') {
            return 'Subscribed';
        }
        return 'Not answered';
    }

    /** Count of guests per tab (for the numbers on the tabs). */
    public function tabCounts(Restaurant $restaurant): array
    {
        $counts = [];
        foreach (self::TABS as $key => $conditions) {
            $q = $this->applyConditions($this->guestQuery($restaurant), $conditions, $restaurant);
            $counts[$key] = (int) $q->count();
        }
        return $counts;
    }

    /* ------------------------------------------------------------------ */
    /*  Who can receive marketing email                                    */
    /* ------------------------------------------------------------------ */

    /** 'unless_unsubscribed' (default) or 'only_after_yes' (a single switch, set by Venyo). */
    public function consentMode(): string
    {
        return Setting::getValue('crm_consent_mode', 'unless_unsubscribed') === 'only_after_yes'
            ? 'only_after_yes'
            : 'unless_unsubscribed';
    }

    /** Is the one-time "have you dined there?" e-mail switched on? (Off unless Venyo turns it on.) */
    public function confirmationEmailsOn(): bool
    {
        return (int) Setting::getValue('crm_confirmation_emails', 0) === 1;
    }

    /** SQL fragment (on a guestQuery row) that is true when we may email this person. */
    public function reachableSql(): string
    {
        // Release B (Boss, 10 November): everyone in the CRM can be e-mailed unless he or she
        // unsubscribed. No confirmation e-mail is needed. An address that failed a check, bounced
        // or was reported as spam (email_status) is never used again.
        $sql = "(g.email IS NOT NULL AND g.email <> ''
                 AND (g.marketing_status IS NULL OR g.marketing_status <> 'unsubscribed')
                 AND g.email_status IS NULL)";

        if ($this->consentMode() === 'only_after_yes') {
            $sql = "($sql AND g.marketing_status = 'subscribed' AND (g.source = 'venyo' OR g.import_status = 'confirmed'))";
        }

        return $sql;
    }

    /**
     * The numbers shown for an audience:
     *  people          everybody who matches
     *  not_reachable   unsubscribed, not confirmed, or without an email
     *  will_receive    people who can really be emailed (billing counts emails really sent)
     *  breakdown       how many of them are New / Returning / Regular / VIP / Inactive
     */
    public function audienceNumbers(Restaurant $restaurant, array $conditions): array
    {
        $base = $this->applyConditions($this->guestQuery($restaurant), $conditions, $restaurant);

        $people = (int) (clone $base)->count();
        $reach = (int) (clone $base)->whereRaw($this->reachableSql())->count();

        $breakdown = [];
        foreach (['new', 'returning', 'regular', 'vip', 'inactive'] as $label) {
            $one = $this->applyConditions(
                $this->applyConditions($this->guestQuery($restaurant), $conditions, $restaurant),
                ['labels' => [$label]],
                $restaurant
            );
            $breakdown[$label] = (int) $one->count();
        }

        return [
            'people'        => $people,
            'not_reachable' => $people - $reach,
            'will_receive'  => $restaurant->crm_paused_at ? 0 : $reach,
            'breakdown'     => $breakdown,
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Guests created by completed reservations                           */
    /* ------------------------------------------------------------------ */

    /**
     * Called when the restaurant presses Complete. Makes sure the diner is a guest
     * of this restaurant and records the "subscribe" tick he gave when booking.
     */
    public function ensureGuestForReservation(Reservation $reservation): ?RestaurantGuest
    {
        $reservation->loadMissing('user');
        $user = $reservation->user;
        if (!$user) {
            return null;
        }

        $guest = RestaurantGuest::where('restaurant_id', $reservation->restaurant_id)
            ->where('user_id', $user->id)
            ->first();

        if (!$guest) {
            $guest = RestaurantGuest::create([
                'restaurant_id'     => $reservation->restaurant_id,
                'user_id'           => $user->id,
                'name'              => $user->name,
                'phone'             => $user->phone,
                'email'             => $user->email,
                'source'            => 'venyo',
                'unsubscribe_token' => Str::random(40),
            ]);
        }

        // Venyo itself now knows this person dined here, so an imported / added contact is confirmed.
        if (in_array($guest->import_status, ['pending', 'never_dined', 'bounced'], true)) {
            $guest->update(['import_status' => 'confirmed', 'import_answered_at' => now()]);
        }

        if ($guest->marketing_status === null) {
            $ticked = Reservation::where('restaurant_id', $reservation->restaurant_id)
                ->where('user_id', $user->id)
                ->where('subscribe_newsletter', true)
                ->exists();
            if ($ticked) {
                $guest->update(['marketing_status' => 'subscribed', 'marketing_status_at' => now()]);
            }
        }

        return $guest;
    }

    /**
     * An imported contact whose e-mail now belongs to a verified Venyo account becomes
     * ONE profile with that diner (visits before Venyo + visits through Venyo).
     */
    public function reconcile(Restaurant $restaurant): void
    {
        $pending = RestaurantGuest::where('restaurant_id', $restaurant->id)
            ->whereNull('user_id')
            ->whereNotNull('email')
            ->where(function ($q) {
                $q->whereNull('import_status')->orWhereNotIn('import_status', ['never_dined', 'bounced']);
            })
            ->get();

        foreach ($pending as $imp) {
            $user = \App\Models\User::whereRaw('LOWER(email) = ?', [Str::lower($imp->email)])
                ->whereNotNull('email_verified_at')
                ->first();
            if (!$user) {
                continue;
            }

            DB::transaction(function () use ($imp, $user, $restaurant) {
                $existing = RestaurantGuest::where('restaurant_id', $restaurant->id)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if (!$existing) {
                    $imp->update(['user_id' => $user->id]);
                    return;
                }

                $last = collect([$existing->prior_last_visit, $imp->prior_last_visit])->filter()->max();
                $marketing = $existing->marketing_status;
                $marketingAt = $existing->marketing_status_at;
                if ($imp->marketing_status === 'unsubscribed') {
                    $marketing = 'unsubscribed';
                    $marketingAt = $imp->marketing_status_at;
                } elseif ($marketing === null && $imp->marketing_status === 'subscribed') {
                    $marketing = 'subscribed';
                    $marketingAt = $imp->marketing_status_at;
                }

                $existing->update([
                    'prior_visits'        => $existing->prior_visits + $imp->prior_visits,
                    'prior_last_visit'    => $last,
                    'prior_spent'         => $existing->prior_spent + $imp->prior_spent,
                    'spend_adjustment'    => $existing->spend_adjustment + $imp->spend_adjustment,
                    'birth_day'           => $existing->birth_day ?: $imp->birth_day,
                    'birth_month'         => $existing->birth_month ?: $imp->birth_month,
                    'marketing_status'    => $marketing,
                    'marketing_status_at' => $marketingAt,
                ]);

                DB::table('restaurant_guest_notes')
                    ->where('restaurant_guest_id', $imp->id)
                    ->update(['restaurant_guest_id' => $existing->id]);

                $imp->delete();
            });
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Adding / importing guests                                          */
    /* ------------------------------------------------------------------ */

    public function isPaused(Restaurant $restaurant): bool
    {
        return $restaurant->crm_paused_at !== null;
    }

    /**
     * Check and clean one row of guest data. Returns [cleanData, error|null].
     * Accepted keys: name, phone, email, previous_visits, last_visit_date,
     * total_spent, birthday, notes.
     */
    public function cleanRow(array $in): array
    {
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            return [null, 'Name is missing'];
        }
        if (mb_strlen($name) > 150) {
            return [null, 'Name is too long'];
        }

        $email = trim((string) ($in['email'] ?? ''));
        if ($email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
                return [null, 'Email is not valid'];
            }
            $email = Str::lower($email);
            if ($problem = app(EmailChecker::class)->problem($email)) {
                return [null, $problem];
            }
        } else {
            $email = null;
        }

        $phone = trim((string) ($in['phone'] ?? ''));
        if ($phone !== '') {
            $phone = preg_replace('/[\s\-\(\)\.]/', '', $phone);
            if (!preg_match('/^\+?\d{8,15}$/', $phone)) {
                return [null, 'Phone is not valid'];
            }
            // Release C6: mobile numbers are written one way (01012345678 or +44...), so the same
            // number typed differently is recognised; other numbers (a landline) stay as typed.
            $phone = \App\Utils\Phone::normalize($phone) ?? $phone;
        } else {
            $phone = null;
        }

        if (!$email && !$phone) {
            return [null, 'Needs a phone or an email'];
        }

        $visitsRaw = trim((string) ($in['previous_visits'] ?? ''));
        $visits = 0;
        if ($visitsRaw !== '') {
            if (!ctype_digit($visitsRaw) || (int) $visitsRaw > 100000) {
                return [null, 'Previous visits must be a whole number'];
            }
            $visits = (int) $visitsRaw;
        }

        $lastVisit = null;
        $lastRaw = trim((string) ($in['last_visit_date'] ?? ''));
        if ($lastRaw !== '') {
            $lastVisit = $this->parseDate($lastRaw);
            if (!$lastVisit) {
                return [null, 'Last visit date is not valid (use YYYY-MM-DD or DD/MM/YYYY)'];
            }
            if ($lastVisit->gt($this->today())) {
                return [null, 'Last visit date is in the future'];
            }
        }
        if ($visits > 0 && !$lastVisit) {
            return [null, 'Last visit date is required when previous visits is more than 0'];
        }
        if ($visits === 0) {
            $lastVisit = null;
        }

        $spentRaw = trim((string) ($in['total_spent'] ?? ''));
        $spent = 0.0;
        if ($spentRaw !== '') {
            $spentRaw = str_replace(',', '', $spentRaw);
            if (!is_numeric($spentRaw) || (float) $spentRaw < 0 || (float) $spentRaw > 100000000) {
                return [null, 'Total spent is not valid'];
            }
            $spent = round((float) $spentRaw, 2);
        }

        $day = null;
        $month = null;
        $bRaw = trim((string) ($in['birthday'] ?? ''));
        if ($bRaw !== '') {
            [$day, $month] = $this->parseDayMonth($bRaw);
            if (!$day) {
                return [null, 'Birthday is not valid (use DD/MM)'];
            }
        }

        $notes = trim((string) ($in['notes'] ?? ''));
        if (mb_strlen($notes) > 2000) {
            return [null, 'Notes are too long'];
        }

        return [[
            'name' => $name, 'email' => $email, 'phone' => $phone,
            'prior_visits' => $visits,
            'prior_last_visit' => $lastVisit ? $lastVisit->toDateString() : null,
            'prior_spent' => $spent,
            'birth_day' => $day, 'birth_month' => $month,
            'notes' => $notes !== '' ? $notes : null,
        ], null];
    }

    protected function parseDate(string $raw): ?Carbon
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
            try {
                $d = Carbon::createFromFormat('!' . $format, $raw, 'Africa/Cairo');
                if ($d && $d->format($format) === $raw) {
                    return $d;
                }
            } catch (\Throwable $e) {
                // try the next format
            }
        }
        return null;
    }

    /** Day and month only. The year, if given, is thrown away on purpose. */
    protected function parseDayMonth(string $raw): array
    {
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $raw, $m)) {
            [$d, $mo] = [(int) $m[3], (int) $m[2]];
        } elseif (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})(?:[\/\-\.]\d{2,4})?$/', $raw, $m)) {
            [$d, $mo] = [(int) $m[1], (int) $m[2]];
        } else {
            return [null, null];
        }
        if ($mo < 1 || $mo > 12 || $d < 1 || $d > 31 || !checkdate($mo, $d, 2024)) {
            return [null, null];
        }
        return [$d, $mo];
    }

    /**
     * Add one cleaned row as a guest. Returns 'added' or 'duplicate'.
     * A person already in the restaurant's list (same e-mail or same phone) is skipped.
     */
    public function addGuest(Restaurant $restaurant, array $clean, GuestImport $import, string $source): string
    {
        $dup = RestaurantGuest::where('restaurant_id', $restaurant->id)
            ->where(function ($q) use ($clean) {
                if ($clean['email']) {
                    $q->orWhereRaw('LOWER(email) = ?', [$clean['email']]);
                }
                if ($clean['phone']) {
                    // Release C6b: the same number written differently counts as the same person; the WHOLE
                    // number is compared (01012345678 = +201012345678 = 00201012345678), so a landline never
                    // matches a different mobile that ends with the same digits.
                    $digits = preg_replace('/\D+/', '', $clean['phone']);
                    $forms = [$digits];
                    if (str_starts_with($digits, '0') && !str_starts_with($digits, '00')) {
                        $forms[] = '20' . substr($digits, 1);   // 01012345678 -> 201012345678
                        $forms[] = '0020' . substr($digits, 1); // -> 00201012345678
                    } else {
                        $forms[] = '00' . $digits;              // +447700900123 -> 00447700900123
                    }
                    $q->orWhere('phone', $clean['phone'])
                        ->orWhereRaw(
                            "REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', '') IN (" . implode(',', array_fill(0, count($forms), '?')) . ')',
                            $forms
                        );

                    // Release C6b: also a guest whose number is only on his Venyo account.
                    $normal = \App\Utils\Phone::normalize($clean['phone']);
                    $accountIds = $normal
                        ? \App\Models\User::where('phone_normalized', $normal)->pluck('id')->all()
                        : [];
                    if ($accountIds) {
                        $q->orWhereIn('user_id', $accountIds);
                    }
                }
            })
            ->exists();
        if ($dup) {
            return 'duplicate';
        }

        $user = null;
        if ($clean['email']) {
            $user = \App\Models\User::whereRaw('LOWER(email) = ?', [$clean['email']])
                ->whereNotNull('email_verified_at')
                ->first();
            if ($user && RestaurantGuest::where('restaurant_id', $restaurant->id)->where('user_id', $user->id)->exists()) {
                return 'duplicate';
            }
        }

        $guest = RestaurantGuest::create([
            'restaurant_id'     => $restaurant->id,
            'user_id'           => $user?->id,
            'name'              => $clean['name'],
            'phone'             => $clean['phone'],
            'email'             => $clean['email'],
            'source'            => $source,
            'guest_import_id'   => $import->id,
            'prior_visits'      => $clean['prior_visits'],
            'prior_last_visit'  => $clean['prior_last_visit'],
            'prior_spent'       => $clean['prior_spent'],
            'birth_day'         => $clean['birth_day'],
            'birth_month'       => $clean['birth_month'],
            'unsubscribe_token' => Str::random(40),
            // The "have you dined there?" e-mail is sent only while Venyo keeps it switched on
            // (admin setting, off since 10 November 2026).
            'import_status'     => ($clean['email'] && $this->confirmationEmailsOn()) ? 'pending' : null,
            'import_confirm_token' => $clean['email'] ? Str::random(40) : null,
        ]);

        if ($clean['notes']) {
            DB::table('restaurant_guest_notes')->insert([
                'restaurant_guest_id' => $guest->id,
                'restaurant_id'       => $restaurant->id,
                'body'                => $clean['notes'],
                'created_at'          => now(),
                'updated_at'          => now(),
            ]);
        }

        return 'added';
    }

    /* ------------------------------------------------------------------ */
    /*  Flags and the 100-flag pause                                       */
    /* ------------------------------------------------------------------ */

    /**
     * A flag is: "I never dined there", an address that failed, or an unsubscribe,
     * on a contact that the restaurant added or imported. At FLAG_LIMIT flags the restaurant's
     * imports and campaigns pause until Venyo reviews.
     */
    public function flag(RestaurantGuest $guest): void
    {
        // Only people the restaurant added or imported can be flagged (not diners who booked through Venyo).
        if ($guest->source === 'venyo' || $guest->flagged_at) {
            return;
        }
        $guest->update(['flagged_at' => now()]);

        $reviewedAt = Restaurant::where('id', $guest->restaurant_id)->value('crm_flags_reviewed_at');

        // After Venyo resumes a restaurant, only the flags that come AFTER that moment are counted.
        $count = RestaurantGuest::where('restaurant_id', $guest->restaurant_id)
            ->whereNotNull('flagged_at')
            ->when($reviewedAt, fn($q) => $q->where('flagged_at', '>', $reviewedAt))
            ->count();

        if ($count >= self::FLAG_LIMIT) {
            Restaurant::where('id', $guest->restaurant_id)
                ->whereNull('crm_paused_at')
                ->update(['crm_paused_at' => now()]);
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Ready-made audiences                                               */
    /* ------------------------------------------------------------------ */

    public function ensureDefaultAudiences(Restaurant $restaurant): void
    {
        if ($restaurant->crm_defaults_seeded_at) {
            return;
        }

        $defaults = [
            ['Birthdays This Month', 'Guests whose birthday is this month', ['birthday_month' => 'current']],
            ['Inactive 30+ Days', 'Guests with no completed visit in the last 30 days', ['labels' => ['inactive']]],
            ['VIP', 'Guests with 5 or more visits', ['labels' => ['vip']]],
            ['High Spenders', 'Guests whose total spent reached your High Spender amount', ['labels' => ['high_spender']]],
        ];

        DB::transaction(function () use ($restaurant, $defaults) {
            $fresh = Restaurant::whereKey($restaurant->id)->lockForUpdate()->first();
            if ($fresh->crm_defaults_seeded_at) {
                return;
            }
            foreach ($defaults as [$name, $description, $conditions]) {
                SavedAudience::create([
                    'restaurant_id' => $restaurant->id,
                    'name'          => $name,
                    'description'   => $description,
                    'conditions'    => $conditions,
                ]);
            }
            $fresh->update(['crm_defaults_seeded_at' => now()]);
            $restaurant->crm_defaults_seeded_at = $fresh->crm_defaults_seeded_at;
        });
    }
}
