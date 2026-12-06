<?php

namespace App\Services;

use App\Mail\CampaignMail;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Models\SavedAudience;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Release B: everything a campaign does.
 *
 *  - the offer (ready-made wording only, the manager never types free text)
 *  - who receives it (the CRM audience, worked out again on the send day)
 *  - launching, credits, sending in small batches between 9 AM and 6 PM Cairo time
 *  - the diner's personal link and the campaign tag on the reservation
 *  - the numbers: Sent, Clicked, Booked and the Venyo ROI
 */
class CampaignService
{
    public const WINDOW_START = 9;   // 9 AM Cairo
    public const WINDOW_END = 18;    // 6 PM Cairo
    public const MAX_ATTEMPTS = 3;

    public const OFFER_TYPES = [
        'general'     => 'General offer',
        'birthday'    => 'Birthday offer',
        'anniversary' => 'Anniversary offer',
        'family'      => 'Family offer',
        'happy_hour'  => 'Happy hour',
        'weekend'     => 'Weekend offer',
        'holiday'     => 'Holiday offer',
        'free_item'   => 'Free item',
    ];

    public const TERMS = [
        'no_other_offers' => 'Not valid with other offers',
        'dine_in_only'    => 'Dine-in only',
    ];

    /** A reservation in one of these states counts as "Booked" (the restaurant accepted it). */
    public const BOOKED_STATUSES = ['accepted', 'completed', 'no_show'];

    public const DAY_NAMES = [0 => 'Sun', 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat'];

    public function __construct(protected CrmService $crm, protected CreditService $credits)
    {
    }

    public function now(): Carbon
    {
        return Carbon::now('Africa/Cairo');
    }

    /* ------------------------------------------------------------------ */
    /*  The offer                                                          */
    /* ------------------------------------------------------------------ */

    /** Check and clean the offer sent by the builder. Returns [offer, error|null]. */
    public function cleanOffer(array $in, Restaurant $restaurant): array
    {
        $type = (string) ($in['type'] ?? '');
        if (!isset(self::OFFER_TYPES[$type])) {
            return [null, 'Choose an offer type.'];
        }

        $benefit = $type === 'free_item' ? 'free_item' : (string) ($in['benefit'] ?? '');
        if (!in_array($benefit, ['percent', 'free_item', 'bogo'], true)) {
            return [null, 'Choose what the diner gets.'];
        }

        $offer = ['type' => $type, 'benefit' => $benefit, 'percent' => null, 'applies_to' => null, 'item_ids' => []];

        $itemIds = $this->ownMenuItemIds($restaurant, (array) ($in['item_ids'] ?? []));

        if ($benefit === 'percent') {
            $percent = (float) ($in['percent'] ?? 0);
            if ($percent <= 0 || $percent > 100) {
                return [null, 'The discount must be between 1 and 100.'];
            }
            $applies = (string) ($in['applies_to'] ?? '');
            if (!in_array($applies, ['whole_bill', 'food_only', 'booker_only', 'selected_dishes'], true)) {
                return [null, 'Choose what the discount applies to.'];
            }
            if ($applies === 'selected_dishes' && !$itemIds) {
                return [null, 'Pick at least one dish from your menu.'];
            }
            $offer['percent'] = round($percent, 2);
            $offer['applies_to'] = $applies;
            $offer['item_ids'] = $applies === 'selected_dishes' ? $itemIds : [];
        } else {
            if (count($itemIds) !== 1) {
                return [null, 'Pick one item from your menu.'];
            }
            $offer['item_ids'] = $itemIds;
        }

        $max = $in['max_guests'] ?? null;
        $offer['max_guests'] = ($max === null || $max === '') ? null : max(1, min(100, (int) $max));
        $offer['terms'] = array_values(array_intersect(array_keys(self::TERMS), (array) ($in['terms'] ?? [])));

        return [$offer, null];
    }

    /** Keep only ids of dishes that belong to this restaurant (ids may arrive hashed). */
    protected function ownMenuItemIds(Restaurant $restaurant, array $raw): array
    {
        $ids = [];
        foreach ($raw as $id) {
            $id = is_numeric($id) ? (int) $id : MenuItem::decodeId((string) $id);
            if ($id) {
                $ids[] = $id;
            }
        }
        if (!$ids) {
            return [];
        }

        return DB::table('menu_items as mi')
            ->join('menu_categories as mc', 'mc.id', '=', 'mi.menu_category_id')
            ->where('mc.restaurant_id', $restaurant->id)
            ->whereIn('mi.id', array_unique($ids))
            ->orderBy('mi.id')
            ->pluck('mi.id')
            ->map(fn($v) => (int) $v)
            ->all();
    }

    protected function percentText($percent): string
    {
        return rtrim(rtrim(number_format((float) $percent, 2, '.', ''), '0'), '.') . '%';
    }

    /** The one-line offer, e.g. "15% off the whole bill". */
    public function offerText(?array $offer): string
    {
        if (!$offer || empty($offer['benefit'])) {
            return '';
        }
        $names = $this->itemNames($offer['item_ids'] ?? []);

        if ($offer['benefit'] === 'percent') {
            $p = $this->percentText($offer['percent']);
            return match ($offer['applies_to']) {
                'food_only'       => "$p off food",
                'booker_only'     => "$p off your own order",
                'selected_dishes' => "$p off " . ($names ? implode(', ', $names) : 'selected dishes'),
                default           => "$p off the whole bill",
            };
        }
        $dish = $names[0] ?? 'item';

        return $offer['benefit'] === 'bogo' ? "Buy one $dish, get one free" : "A free $dish";
    }

    public function itemNames(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        return MenuItem::whereIn('id', $ids)->orderBy('id')->pluck('name_en')->all();
    }

    /** Up to 3 dish photos (only dishes that really have a photo). */
    public function itemPhotos(?array $offer): array
    {
        $ids = $offer['item_ids'] ?? [];
        if (!$ids) {
            return [];
        }
        return MenuItem::whereIn('id', $ids)->whereNotNull('image_url')->where('image_url', '<>', '')
            ->orderBy('id')->limit(3)->get()->map(fn($i) => $i->url)->filter()->values()->all();
    }

    /** The opening sentence of the e-mail, by offer type (ready-made wording). */
    public function introLine(?array $offer, string $restaurantName): string
    {
        return match ($offer['type'] ?? 'general') {
            'birthday'    => "Happy birthday month! $restaurantName would love to celebrate with you.",
            'anniversary' => "$restaurantName would love to celebrate your anniversary with you.",
            'family'      => "Bring the family. $restaurantName has an offer for you.",
            'happy_hour'  => "It is happy hour at $restaurantName, and here is an offer for you.",
            'weekend'     => "Make it a weekend at $restaurantName. Here is an offer for you.",
            'holiday'     => "Celebrate the holiday at $restaurantName. Here is an offer for you.",
            'free_item'   => "$restaurantName has a treat for you.",
            default       => "$restaurantName has an offer for you.",
        };
    }

    public function periodText(Campaign $c): string
    {
        if (!$c->start_date || !$c->end_date) {
            return '';
        }
        return $c->start_date->format('j M Y') . ' to ' . $c->end_date->format('j M Y');
    }

    public function daysText(Campaign $c): string
    {
        $days = array_map('intval', (array) $c->days);
        if (count($days) >= 7 || !$days) {
            return 'Every day';
        }
        // Show Monday first, the way the builder shows the buttons.
        $order = [1, 2, 3, 4, 5, 6, 0];
        return implode(', ', array_map(fn($d) => self::DAY_NAMES[$d], array_values(array_intersect($order, $days))));
    }

    public function hoursText(Campaign $c): string
    {
        if (!$c->time_from || !$c->time_to) {
            return 'All day';
        }
        return Carbon::parse($c->time_from)->format('g:i A') . ' to ' . Carbon::parse($c->time_to)->format('g:i A');
    }

    /** The terms printed in the e-mail and shown to the host. */
    public function termsLines(Campaign $c): array
    {
        $offer = (array) $c->offer;
        $lines = [];
        if ($c->start_date && $c->end_date) {
            $lines[] = 'Valid from ' . $this->periodText($c);
        }
        $lines[] = 'Days: ' . $this->daysText($c);
        $lines[] = 'Hours: ' . $this->hoursText($c);
        if (!empty($offer['max_guests'])) {
            $lines[] = 'Up to ' . (int) $offer['max_guests'] . ' guests';
        }
        if (in_array($offer['benefit'] ?? '', ['free_item', 'bogo'], true)) {
            $lines[] = 'One per reservation';
        }
        foreach ((array) ($offer['terms'] ?? []) as $term) {
            if (isset(self::TERMS[$term])) {
                $lines[] = self::TERMS[$term];
            }
        }
        $lines[] = 'Book through the button in this e-mail. The offer works once, for you only.';

        return $lines;
    }

    public function subject(Campaign $c): string
    {
        return ($c->restaurant->name_en ?? 'A restaurant') . ': ' . $this->offerText((array) $c->offer);
    }

    /* ------------------------------------------------------------------ */
    /*  The audience                                                       */
    /* ------------------------------------------------------------------ */

    /** The live conditions of the campaign's audience. Null when the saved audience was deleted. */
    public function conditionsFor(Campaign $c): ?array
    {
        if ($c->audience_type === 'all') {
            return [];
        }
        if ($c->audience_type === 'saved' && $c->saved_audience_id) {
            $audience = SavedAudience::where('restaurant_id', $c->restaurant_id)->find($c->saved_audience_id);
            return $audience ? ($audience->conditions ?? []) : null;
        }
        return null;
    }

    public function weeklyLimit(): int
    {
        return max(0, (int) Setting::getValue('campaign_weekly_limit', 0));
    }

    /** E-mail addresses that already reached the weekly limit (empty when there is no limit). */
    protected function overLimitEmails(): array
    {
        $limit = $this->weeklyLimit();
        if ($limit <= 0) {
            return [];
        }
        return DB::table('campaign_recipients')
            ->where('status', 'sent')
            ->where('sent_at', '>=', now()->subDays(7))
            ->groupBy('email')
            ->havingRaw('COUNT(*) >= ?', [$limit])
            ->pluck('email')
            ->map(fn($e) => strtolower($e))
            ->all();
    }

    /** The people who would get the e-mail right now: id, user_id, name, email. */
    public function recipientRows(Restaurant $restaurant, array $conditions): \Illuminate\Support\Collection
    {
        $rows = $this->crm->applyConditions($this->crm->guestQuery($restaurant), $conditions, $restaurant)
            ->whereRaw($this->crm->reachableSql())
            ->orderBy('g.id')
            ->get(['g.id', 'g.user_id', 'g.name', 'g.email']);

        $blocked = $this->overLimitEmails();
        if ($blocked) {
            $rows = $rows->reject(fn($r) => in_array(strtolower((string) $r->email), $blocked, true))->values();
        }

        // One e-mail address gets one e-mail, even if it appears twice in the list.
        return $rows->unique(fn($r) => strtolower((string) $r->email))->values();
    }

    /** The numbers shown in the builder (Screens 6 and 9). */
    public function numbers(Campaign $c): array
    {
        $restaurant = $c->restaurant;
        $conditions = $this->conditionsFor($c);
        if ($conditions === null) {
            return ['people' => 0, 'not_reachable' => 0, 'will_receive' => 0, 'breakdown' => [], 'audience_missing' => true]
                + $this->costNumbers($restaurant, 0);
        }

        $numbers = $this->crm->audienceNumbers($restaurant, $conditions);
        $willReceive = $this->recipientRows($restaurant, $conditions)->count();

        return [
            'people'        => (int) $numbers['people'],
            'not_reachable' => max(0, (int) $numbers['people'] - $willReceive),
            'will_receive'  => $willReceive,
            'breakdown'     => $numbers['breakdown'] ?? [],
            'audience_missing' => false,
        ] + $this->costNumbers($restaurant, $willReceive);
    }

    public function costNumbers(Restaurant $restaurant, int $emails): array
    {
        $price = $this->credits->price();
        $balance = $this->credits->balance($restaurant);

        return [
            'credits_needed'  => $emails,
            'credit_price'    => $price,
            'cost_egp'        => round($emails * $price, 2),
            'credit_balance'  => $balance,
            'credits_missing' => max(0, $emails - $balance),
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Schedule checks and launch                                         */
    /* ------------------------------------------------------------------ */

    /** The first moment at or after $t that is inside the 9 AM - 6 PM window. */
    public function nextWindow(Carbon $t): Carbon
    {
        $t = $t->copy()->timezone('Africa/Cairo');
        if ($t->hour < self::WINDOW_START) {
            return $t->copy()->setTime(self::WINDOW_START, 0, 0);
        }
        if ($t->hour >= self::WINDOW_END) {
            return $t->copy()->addDay()->setTime(self::WINDOW_START, 0, 0);
        }
        return $t;
    }

    public function inWindow(?Carbon $t = null): bool
    {
        $hour = ($t ?: $this->now())->copy()->timezone('Africa/Cairo')->hour;
        return $hour >= self::WINDOW_START && $hour < self::WINDOW_END;
    }

    /** Check the schedule step. Returns an error text or null. */
    public function scheduleError(Campaign $c): ?string
    {
        $today = $this->now()->startOfDay();

        if (trim((string) $c->name) === '') {
            return 'Give the campaign a name.';
        }
        if (!$c->start_date || !$c->end_date) {
            return 'Choose the start and end dates of the offer.';
        }
        if ($c->end_date->lt($c->start_date)) {
            return 'The end date is before the start date.';
        }
        if ($c->end_date->lt($today)) {
            return 'The offer period has already ended.';
        }
        $days = array_map('intval', (array) $c->days);
        if (!$days) {
            return 'Choose at least one day of the week.';
        }
        $found = false;
        for ($d = $c->start_date->copy(), $i = 0; $d->lte($c->end_date) && $i < 400; $d->addDay(), $i++) {
            if (in_array($d->dayOfWeek, $days, true)) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            return 'None of the chosen days falls inside the offer period.';
        }
        if (($c->time_from && !$c->time_to) || (!$c->time_from && $c->time_to)) {
            return 'Fill both "From" and "To", or leave both empty.';
        }
        if ($c->time_from && $c->time_to && $c->time_to <= $c->time_from) {
            return 'The "To" time must be later than the "From" time.';
        }
        if (!in_array($c->send_mode, ['now', 'later'], true)) {
            return 'Choose when to send the e-mail.';
        }
        if ($c->send_mode === 'later') {
            if (!$c->send_at) {
                return 'Choose the date and time to send the e-mail.';
            }
            if ($c->send_at->lt($this->now())) {
                return 'The send time is in the past.';
            }
            if (!$this->inWindow($c->send_at)) {
                return 'E-mails go out only between 9 AM and 6 PM.';
            }
            if ($c->send_at->copy()->startOfDay()->gt($c->end_date)) {
                return 'The send date is after the end of the offer.';
            }
        }

        return null;
    }

    public function isPaused(Restaurant $restaurant): bool
    {
        return $restaurant->crm_paused_at !== null || $restaurant->campaigns_paused_at !== null;
    }

    /**
     * Launch a finished draft: it becomes Scheduled and the sender picks it up.
     * Returns an error text or null.
     */
    public function launch(Campaign $c, bool $honorTick): ?string
    {
        $restaurant = $c->restaurant;

        if ($c->status !== 'draft') {
            return 'This campaign was already launched.';
        }
        if ($this->isPaused($restaurant)) {
            return 'Venyo has paused your campaigns for a review. Please contact Venyo.';
        }
        [$offer, $offerError] = $this->cleanOffer((array) $c->offer, $restaurant);
        if ($offerError) {
            return $offerError;
        }
        if ($error = $this->scheduleError($c)) {
            return $error;
        }
        if (!$honorTick) {
            return 'Please confirm that your restaurant will honor this offer.';
        }

        $numbers = $this->numbers($c);
        if (!empty($numbers['audience_missing'])) {
            return 'The saved audience of this campaign no longer exists. Choose the audience again.';
        }
        if ($numbers['will_receive'] < 1) {
            return 'Nobody in this audience can be e-mailed.';
        }
        if ($numbers['credits_missing'] > 0) {
            return 'You need ' . $numbers['credits_needed'] . ' credits and have ' . $numbers['credit_balance']
                . '. Please buy ' . $numbers['credits_missing'] . ' more credits first.';
        }

        $sendAt = $c->send_mode === 'later' ? $c->send_at : $this->nextWindow($this->now());

        $c->update([
            'offer'              => $offer,
            'offer_text'         => $this->offerText($offer),
            'status'             => 'scheduled',
            'send_at'            => $sendAt,
            'honor_confirmed_at' => now(),
            'launched_at'        => now(),
            'hold_reason'        => null,
        ]);

        return null;
    }

    /* ------------------------------------------------------------------ */
    /*  Sending                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * The send moment of one Scheduled campaign: the audience is worked out again, the credits are
     * taken for exactly that number, and the e-mails are put in the outbox.
     */
    public function start(Campaign $campaign): void
    {
        DB::transaction(function () use ($campaign) {
            $c = Campaign::where('id', $campaign->id)->lockForUpdate()->first();
            if (!$c || $c->status !== 'scheduled') {
                return;
            }
            $restaurant = $c->restaurant;
            if (!$restaurant || $this->isPaused($restaurant)) {
                return; // waits until Venyo resumes the restaurant
            }
            if ($c->end_date && $c->end_date->lt($this->now()->startOfDay())) {
                $c->update(['status' => 'cancelled', 'hold_reason' => 'The offer period ended before the e-mail could be sent.']);
                return;
            }

            $conditions = $this->conditionsFor($c);
            $rows = $conditions === null ? collect() : $this->recipientRows($restaurant, $conditions);
            if ($rows->isEmpty()) {
                $c->update(['status' => 'cancelled', 'hold_reason' => 'Nobody in the audience could be e-mailed on the send day.']);
                return;
            }

            $count = $rows->count();
            $balance = $this->credits->change($restaurant->id, -$count, 'campaign', [
                'campaign_id' => $c->id,
                'note'        => 'Campaign "' . $c->name . '": ' . $count . ' e-mails',
            ]);
            if ($balance === null) {
                $reason = 'Waiting for credits: ' . $count . ' needed, ' . $this->credits->balance($restaurant) . ' in the balance.';
                if ($c->hold_reason !== $reason) {
                    $c->update(['hold_reason' => $reason]);
                }
                return;
            }

            $now = now();
            foreach ($rows->chunk(500) as $chunk) {
                DB::table('campaign_recipients')->insert($chunk->map(fn($r) => [
                    'campaign_id'         => $c->id,
                    'restaurant_id'       => $restaurant->id,
                    'restaurant_guest_id' => $r->id,
                    'user_id'             => $r->user_id,
                    'email'               => strtolower((string) $r->email),
                    'name'                => $r->name,
                    'token'               => Str::random(40),
                    'status'              => 'queued',
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ])->all());
            }

            $c->update([
                'status'              => 'active',
                'sending_started_at'  => $now,
                'recipients_count'    => $count,
                'credits_charged'     => $count,
                'credit_price'        => $this->credits->price(),
                'audience_conditions' => $conditions,
                'hold_reason'         => null,
            ]);
        });
    }

    /** Send up to $limit waiting e-mails (all restaurants together). Returns how many were sent. */
    public function sendBatch(int $limit): int
    {
        $ids = DB::table('campaign_recipients as cr')
            ->join('campaigns as c', 'c.id', '=', 'cr.campaign_id')
            ->join('restaurants as r', 'r.id', '=', 'c.restaurant_id')
            ->where('cr.status', 'queued')
            ->where('c.status', 'active')
            ->whereNull('r.crm_paused_at')
            ->whereNull('r.campaigns_paused_at')
            ->orderBy('cr.id')
            ->limit($limit)
            ->pluck('cr.id');

        $sent = 0;
        foreach ($ids as $id) {
            // Claim the row first so two overlapping runs can never send twice.
            $claimed = CampaignRecipient::where('id', $id)->where('status', 'queued')
                ->update(['status' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
            if (!$claimed) {
                continue;
            }
            $recipient = CampaignRecipient::with('campaign.restaurant', 'guest')->find($id);

            // The diner may have unsubscribed after the launch: no e-mail, and (decided) no credit back.
            if (!$recipient->guest || $recipient->guest->marketing_status === 'unsubscribed') {
                $recipient->update(['status' => 'skipped', 'error' => 'Unsubscribed before sending']);
                continue;
            }

            try {
                Mail::to($recipient->email)->send(new CampaignMail($recipient));
                $recipient->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
                $sent++;
            } catch (\Throwable $e) {
                Log::error('Campaign e-mail failed', ['recipient_id' => $id, 'error' => $e->getMessage()]);
                if ($recipient->attempts >= self::MAX_ATTEMPTS) {
                    // It never left Venyo: the restaurant gets this one credit back.
                    $recipient->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);
                    $this->credits->change($recipient->restaurant_id, 1, 'refund_failed', [
                        'campaign_id' => $recipient->campaign_id,
                        'note'        => 'E-mail could not be sent',
                    ]);
                } else {
                    $recipient->update(['status' => 'queued', 'error' => mb_substr($e->getMessage(), 0, 250)]);
                }
            }
        }

        // Rows stuck in "sending" for 15 minutes (a crashed run) go back to the outbox.
        CampaignRecipient::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(15))
            ->update(['status' => 'queued']);

        // Mark campaigns whose outbox is empty.
        Campaign::where('status', 'active')->whereNull('sending_finished_at')->get()->each(function (Campaign $c) {
            $left = CampaignRecipient::where('campaign_id', $c->id)->whereIn('status', ['queued', 'sending'])->exists();
            if (!$left) {
                $c->update(['sending_finished_at' => now()]);
            }
        });

        return $sent;
    }

    /** Called every minute by the scheduler. */
    public function tick(bool $ignoreWindow = false): array
    {
        $today = $this->now()->startOfDay();

        // Offer period over: Active becomes Completed.
        Campaign::where('status', 'active')->whereNotNull('sending_finished_at')
            ->where('end_date', '<', $today->toDateString())
            ->update(['status' => 'completed']);

        if (!$ignoreWindow && !$this->inWindow()) {
            return ['started' => 0, 'sent' => 0];
        }

        $started = 0;
        Campaign::where('status', 'scheduled')->where('send_at', '<=', now())->orderBy('send_at')->get()
            ->each(function (Campaign $c) use (&$started) {
                $this->start($c);
                $started++;
            });

        $batch = max(1, min(500, (int) Setting::getValue(Setting::CRM_BATCH_SIZE, 20)));

        return ['started' => $started, 'sent' => $this->sendBatch($batch)];
    }

    /* ------------------------------------------------------------------ */
    /*  Bounces, complaints and the automatic pause                        */
    /* ------------------------------------------------------------------ */

    /** An address failed (bounce) or its owner pressed "spam" (complaint). Called by the SES webhook. */
    public function recordEmailEvent(string $email, string $kind): void
    {
        $email = strtolower(trim($email));
        if ($email === '' || !in_array($kind, ['bounce', 'complaint'], true)) {
            return;
        }

        // The address is blocked for every restaurant from now on.
        $update = ['email_status' => $kind === 'bounce' ? 'bounced' : 'complained', 'updated_at' => now()];
        if ($kind === 'complaint') {
            $update['marketing_status'] = 'unsubscribed';
            $update['marketing_status_at'] = now();
        }
        DB::table('restaurant_guests')->whereRaw('LOWER(email) = ?', [$email])->update($update);

        // The most recent campaign e-mail to this address carries the event.
        $recipient = CampaignRecipient::where('email', $email)->where('status', 'sent')->orderByDesc('sent_at')->first();
        if (!$recipient) {
            return;
        }
        $column = $kind === 'bounce' ? 'bounced_at' : 'complained_at';
        if (!$recipient->{$column}) {
            $recipient->update([$column => now()]);
        }
        $this->checkAutoPause($recipient->campaign);
    }

    /**
     * Automatic pause (admin setting): more than X failed addresses among the first 100 e-mails of a
     * campaign, or Y spam complaints per 1,000 sent, pauses the restaurant's campaigns and e-mails Venyo.
     */
    public function checkAutoPause(?Campaign $c): void
    {
        if (!$c || !(int) Setting::getValue('campaign_autopause', 1)) {
            return;
        }
        $restaurant = $c->restaurant;
        if (!$restaurant || $restaurant->campaigns_paused_at) {
            return;
        }

        $maxBounces = max(0, (int) Setting::getValue('campaign_pause_bounces', 3));
        $perThousand = max(0.0, (float) Setting::getValue('campaign_pause_complaints', 1));

        // Release B1: after Venyo presses Resume, only failed addresses and complaints that come
        // AFTER that moment count. Otherwise the very next one would pause the restaurant again.
        $since = Setting::getValue('campaigns_resumed_at_' . $restaurant->id);

        $first100 = CampaignRecipient::where('campaign_id', $c->id)->where('status', 'sent')->orderBy('sent_at')->orderBy('id')->limit(100)->pluck('id');
        $bounces = CampaignRecipient::whereIn('id', $first100)->whereNotNull('bounced_at')
            ->when($since, fn($q) => $q->where('bounced_at', '>', $since))->count();

        $sent = CampaignRecipient::where('campaign_id', $c->id)->where('status', 'sent')->count();
        $complaints = CampaignRecipient::where('campaign_id', $c->id)->whereNotNull('complained_at')
            ->when($since, fn($q) => $q->where('complained_at', '>', $since))->count();

        $reason = null;
        if ($maxBounces > 0 && $bounces > $maxBounces) {
            $reason = "$bounces of the first " . count($first100) . ' e-mails of campaign "' . $c->name . '" could not be delivered.';
        } elseif ($perThousand > 0 && $complaints > 0 && ($complaints / max(1000, $sent)) * 1000 >= $perThousand) {
            $reason = "$complaints spam complaint(s) on campaign \"" . $c->name . "\" ($sent e-mails sent).";
        }
        if (!$reason) {
            return;
        }

        DB::table('restaurants')->where('id', $restaurant->id)->whereNull('campaigns_paused_at')
            ->update(['campaigns_paused_at' => now(), 'campaigns_paused_reason' => mb_substr($reason, 0, 255)]);

        AdminAlert::send(
            'Campaigns paused: ' . ($restaurant->name_en ?? ('restaurant #' . $restaurant->id)),
            "Venyo paused the campaigns of " . ($restaurant->name_en ?? 'a restaurant') . " automatically.\n\nReason: $reason\n\n"
            . "Nothing more is sent for this restaurant until you press Resume in the admin dashboard (Campaigns page)."
        );
    }

    /* ------------------------------------------------------------------ */
    /*  The diner's personal link and the campaign tag                     */
    /* ------------------------------------------------------------------ */

    public function findRecipient(?string $token): ?CampaignRecipient
    {
        $token = (string) $token;
        if (strlen($token) < 20 || strlen($token) > 64) {
            return null;
        }
        return CampaignRecipient::with('campaign.restaurant')->where('token', $token)->first();
    }

    /** True when this diner already used the offer (a live booking, a visit, a no-show or his own cancellation). */
    public function isUsed(CampaignRecipient $recipient, ?int $exceptReservationId = null): bool
    {
        return Reservation::where('campaign_recipient_id', $recipient->id)
            ->when($exceptReservationId, fn($q) => $q->where('id', '!=', $exceptReservationId))
            ->where(function ($q) {
                $q->whereIn('status', ['pending', 'accepted', 'completed', 'no_show'])
                    ->orWhere(fn($h) => $h->where('status', 'hold')->where('locked_until', '>', now()))
                    ->orWhere(fn($x) => $x->where('status', 'canceled')->where('canceled_by', 'diner'));
            })
            ->exists();
    }

    /** Does a booking on this date and time match the offer period, days and hours? */
    public function matches(Campaign $c, string $date, ?string $time): bool
    {
        $d = Carbon::parse($date)->startOfDay();
        if (!$c->start_date || !$c->end_date || $d->lt($c->start_date) || $d->gt($c->end_date)) {
            return false;
        }
        $days = array_map('intval', (array) $c->days);
        if ($days && !in_array($d->dayOfWeek, $days, true)) {
            return false;
        }
        if ($c->time_from && $c->time_to && $time) {
            $t = Carbon::parse($time)->format('H:i:s');
            if ($t < Carbon::parse($c->time_from)->format('H:i:s') || $t > Carbon::parse($c->time_to)->format('H:i:s')) {
                return false;
            }
        }
        return true;
    }

    /** State of the link: valid, used, ended, not_started. */
    public function linkState(CampaignRecipient $recipient): string
    {
        $c = $recipient->campaign;
        if (!$c || !in_array($c->status, ['active', 'completed'], true)) {
            return 'ended';
        }
        if ($c->status === 'completed' || ($c->end_date && $c->end_date->lt($this->now()->startOfDay()))) {
            return 'ended';
        }
        return $this->isUsed($recipient) ? 'used' : 'valid';
    }

    /** What the diner's page shows for a link (also records the first click). */
    public function linkInfo(CampaignRecipient $recipient, bool $recordClick = true): array
    {
        $c = $recipient->campaign;
        if ($recordClick && !$recipient->clicked_at && $recipient->status === 'sent') {
            $recipient->update(['clicked_at' => now()]);
        }

        return [
            'state'      => $this->linkState($recipient),
            'restaurant' => $c->restaurant->name_en ?? null,
            'slug'       => $c->restaurant->slug ?? null,
            'offer'      => $c->offer_text,
            'period'     => $this->periodText($c),
            'start_date' => optional($c->start_date)->format('Y-m-d'),
            'end_date'   => optional($c->end_date)->format('Y-m-d'),
            'days'       => array_map('intval', (array) $c->days),
            'days_text'  => $this->daysText($c),
            'hours_text' => $this->hoursText($c),
            'time_from'  => $c->time_from,
            'time_to'    => $c->time_to,
            'terms'      => $this->termsLines($c),
        ];
    }

    /**
     * Put the campaign tag on a new booking when everything matches. Returns a short note for
     * the diner (null when the tag was put, or a reason when it was not).
     */
    public function attach(Reservation $reservation, ?string $token, User $user): ?string
    {
        $recipient = $this->findRecipient($token);
        if (!$recipient) {
            return null;
        }
        $c = $recipient->campaign;
        if (!$c || $c->restaurant_id !== $reservation->restaurant_id) {
            return null;
        }
        // The link belongs to one diner. A friend who books with his own account gets no tag.
        $own = ($recipient->user_id && $recipient->user_id === $user->id)
            || strtolower((string) $user->email) === strtolower((string) $recipient->email);
        if (!$own) {
            return 'This offer belongs to another guest, so this booking is a normal one.';
        }
        $state = $this->linkState($recipient);
        if ($state === 'ended') {
            return 'This offer has ended, so this booking is a normal one.';
        }
        if ($this->isUsed($recipient, $reservation->id)) {
            return 'You have already used this offer, so this booking is a normal one.';
        }
        if (!$this->matches($c, $reservation->reservation_date->format('Y-m-d'), $reservation->reservation_time)) {
            return 'The date or time you chose is outside the offer, so this booking is a normal one.';
        }

        $reservation->update(['campaign_id' => $c->id, 'campaign_recipient_id' => $recipient->id]);
        if (!$recipient->user_id) {
            $recipient->update(['user_id' => $user->id]);
        }

        return null;
    }

    /** The tag the host sees on a reservation (null when there is none). */
    public function tagFor(?Campaign $c): ?array
    {
        if (!$c) {
            return null;
        }
        return [
            'campaign' => $c->name,
            'offer'    => $c->offer_text,
            'period'   => $this->periodText($c),
            'terms'    => $this->termsLines($c),
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Numbers of one campaign (Screens 5, 10 and 11)                     */
    /* ------------------------------------------------------------------ */

    public function stats(Campaign $c): array
    {
        $by = DB::table('campaign_recipients')->where('campaign_id', $c->id)
            ->selectRaw("SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed")
            ->selectRaw("SUM(CASE WHEN status IN ('queued','sending') THEN 1 ELSE 0 END) AS waiting")
            ->selectRaw('SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) AS clicked')
            ->selectRaw('SUM(CASE WHEN bounced_at IS NOT NULL THEN 1 ELSE 0 END) AS bounced')
            ->selectRaw('SUM(CASE WHEN complained_at IS NOT NULL THEN 1 ELSE 0 END) AS complaints')
            ->selectRaw('SUM(CASE WHEN unsubscribed_at IS NOT NULL THEN 1 ELSE 0 END) AS unsubscribed')
            ->first();

        $booked = Reservation::where('campaign_id', $c->id)->whereIn('status', self::BOOKED_STATUSES);
        $bookedCount = (clone $booked)->count();
        $guests = (int) (clone $booked)->sum('guests_count');
        $bookedIds = (clone $booked)->pluck('id');

        $preorders = DB::table('orders')->whereIn('reservation_id', $bookedIds)->where('payment_status', 'paid');
        $preorderCount = (clone $preorders)->distinct()->count('reservation_id');
        $preorderTotal = (float) (clone $preorders)->sum('total');

        $sent = (int) ($by->sent ?? 0);
        $clicked = (int) ($by->clicked ?? 0);
        $avgSpend = $c->restaurant ? (float) $c->restaurant->average_spend : 0.0;
        $cost = round((int) $c->credits_charged * (float) $c->credit_price, 2);

        // Venyo ROI (Boss, 10 Nov): (guests x average spend per guest + pre-order amounts - campaign cost) / campaign cost.
        $revenue = round($guests * $avgSpend + $preorderTotal, 2);
        $roi = ($cost > 0 && $avgSpend > 0) ? round(($revenue - $cost) / $cost * 100, 1) : null;

        return [
            'sent'            => $sent,
            'failed'          => (int) ($by->failed ?? 0),
            'waiting'         => (int) ($by->waiting ?? 0),
            'not_delivered'   => (int) ($by->bounced ?? 0),
            'complaints'      => (int) ($by->complaints ?? 0),
            'unsubscribed'    => (int) ($by->unsubscribed ?? 0),
            'clicked'         => $clicked,
            'booked'          => $bookedCount,
            'click_rate'      => $sent ? round($clicked / $sent * 100, 1) : null,
            'booking_rate'    => $sent ? round($bookedCount / $sent * 100, 1) : null,
            'guests_booked'   => $guests,
            'avg_party'       => $bookedCount ? round($guests / $bookedCount, 1) : null,
            'preorder_count'  => $preorderCount,
            'preorder_total'  => round($preorderTotal, 2),
            'average_spend'   => $avgSpend > 0 ? $avgSpend : null,
            'cost_egp'        => $cost,
            'credits_charged' => (int) $c->credits_charged,
            'revenue'         => $revenue,
            'roi_percent'     => $roi,
        ];
    }

    /** The status shown to the manager (Draft, Scheduled, Active, Completed, Cancelled). */
    public function statusLabel(Campaign $c): string
    {
        return ucfirst($c->status);
    }
}
