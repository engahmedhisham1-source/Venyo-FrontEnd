<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Models\SavedAudience;
use App\Services\CampaignService;
use App\Services\CreditService;
use App\Services\CrmService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Release B: the Campaigns area of the restaurant dashboard (Screens 5 to 11).
 * The diner's e-mail address is never sent to the restaurant by any method here.
 */
class CampaignController extends BaseController
{
    public function __construct(
        protected CampaignService $campaigns,
        protected CrmService $crm,
        protected CreditService $credits
    ) {
    }

    protected function restaurant(Request $request): ?Restaurant
    {
        return $request->user()->restaurant;
    }

    protected function find(Restaurant $restaurant, string $id): ?Campaign
    {
        $real = is_numeric($id) ? (int) $id : Campaign::decodeId($id);
        return $real ? Campaign::where('restaurant_id', $restaurant->id)->find($real) : null;
    }

    /* ------------------------------------------------------------------ */
    /*  Screen 5: the list                                                 */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): JsonResponse
    {
        $restaurant = $this->restaurant($request);
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $all = Campaign::where('restaurant_id', $restaurant->id)->where('status', '!=', 'cancelled')->orderByDesc('id')->get();

        $rows = [];
        $totals = ['sent' => 0, 'clicked' => 0, 'booked' => 0, 'guests' => 0, 'revenue' => 0.0, 'cost' => 0.0];
        foreach ($all as $c) {
            $started = in_array($c->status, ['active', 'completed'], true);
            $stats = $started ? $this->campaigns->stats($c) : null;
            if ($stats) {
                $totals['sent'] += $stats['sent'];
                $totals['clicked'] += $stats['clicked'];
                $totals['booked'] += $stats['booked'];
                $totals['guests'] += $stats['guests_booked'];
                $totals['revenue'] += $stats['revenue'];
                $totals['cost'] += $stats['cost_egp'];
            }
            $rows[] = [
                'id'          => $c->hashed_id,
                'name'        => $c->name,
                'status'      => $c->status,
                'step'        => (int) $c->step,
                'audience'    => $this->audienceName($c),
                'people'      => $started ? (int) $c->recipients_count : null,
                'period'      => $this->campaigns->periodText($c),
                'send_at'     => $c->send_at?->toIso8601String(),
                'hold_reason' => $c->hold_reason,
                'sent'        => $stats['sent'] ?? null,
                'clicked'     => $stats['clicked'] ?? null,
                'booked'      => $stats['booked'] ?? null,
                'roi_percent' => $stats['roi_percent'] ?? null,
            ];
        }

        $counts = ['all' => 0, 'active' => 0, 'scheduled' => 0, 'completed' => 0, 'draft' => 0];
        foreach ($all as $c) {
            $counts['all']++;
            if (isset($counts[$c->status])) {
                $counts[$c->status]++;
            }
        }

        $avgSpend = (float) $restaurant->average_spend;
        $totalRoi = ($totals['cost'] > 0 && $avgSpend > 0)
            ? round(($totals['revenue'] - $totals['cost']) / $totals['cost'] * 100, 1)
            : null;

        return $this->success([
            'campaigns' => $rows,
            'counts'    => $counts,
            'boxes'     => [
                'total_campaigns'  => $counts['all'] - $counts['draft'],   // drafts are not counted
                'active_campaigns' => $counts['active'],
                'emails_sent'      => $totals['sent'],
                'bookings'         => $totals['booked'],
            ],
            'totals'    => [
                'sent'         => $totals['sent'],
                'clicked'      => $totals['clicked'],
                'booked'       => $totals['booked'],
                'guests'       => $totals['guests'],
                'click_rate'   => $totals['sent'] ? round($totals['clicked'] / $totals['sent'] * 100, 1) : null,
                'booking_rate' => $totals['sent'] ? round($totals['booked'] / $totals['sent'] * 100, 1) : null,
                'cost_egp'     => round($totals['cost'], 2),
                'revenue'      => round($totals['revenue'], 2),
                'roi_percent'  => $totalRoi,
            ],
            'paused'        => $this->campaigns->isPaused($restaurant),
            'paused_reason' => $restaurant->campaigns_paused_reason,
            'balance'       => $this->credits->balance($restaurant),
            'credit_price'  => $this->credits->price(),
            'average_spend' => $avgSpend > 0 ? $avgSpend : null,
        ]);
    }

    protected function audienceName(Campaign $c): ?string
    {
        if ($c->audience_type === 'all') {
            return 'All Customers';
        }
        if ($c->audience_type === 'saved') {
            return SavedAudience::where('id', $c->saved_audience_id)->value('name') ?? $c->audience_name;
        }
        return null;
    }

    /* ------------------------------------------------------------------ */
    /*  Average spend per guest (used by the Venyo ROI)                    */
    /* ------------------------------------------------------------------ */

    public function updateSettings(Request $request): JsonResponse
    {
        $restaurant = $this->restaurant($request);
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }
        $validator = Validator::make($request->all(), [
            'average_spend' => 'required|numeric|min:1|max:1000000',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }
        $restaurant->update(['average_spend' => round((float) $request->input('average_spend'), 2)]);

        return $this->success(['average_spend' => (float) $restaurant->average_spend], 'Average spend per guest saved.');
    }

    /* ------------------------------------------------------------------ */
    /*  The builder (Screens 6 to 9)                                       */
    /* ------------------------------------------------------------------ */

    /** Everything the builder needs to draw its choices. */
    public function options(Request $request): JsonResponse
    {
        $restaurant = $this->restaurant($request);
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }
        $this->crm->ensureDefaultAudiences($restaurant);
        $this->crm->reconcile($restaurant);

        $audiences = SavedAudience::where('restaurant_id', $restaurant->id)->orderBy('id')->get()
            ->map(fn($a) => [
                'id'     => $a->hashed_id,
                'name'   => $a->name,
                'people' => (int) $this->crm->audienceNumbers($restaurant, $a->conditions ?? [])['people'],
            ]);

        $items = MenuItem::whereIn('menu_category_id', $restaurant->menuCategories()->pluck('id'))
            ->with('category')->orderBy('menu_category_id')->orderBy('name_en')->get()
            ->map(fn($i) => [
                'id'       => $i->hashed_id,
                'name'     => $i->name_en,
                'category' => $i->category->name_en ?? '',
                'photo'    => $i->url,
            ]);

        return $this->success([
            'offer_types'  => CampaignService::OFFER_TYPES,
            'terms'        => CampaignService::TERMS,
            'audiences'    => $audiences,
            'all_people'   => (int) $this->crm->audienceNumbers($restaurant, [])['people'],
            'menu_items'   => $items,
            'window'       => ['from' => CampaignService::WINDOW_START, 'to' => CampaignService::WINDOW_END],
            'in_window'    => $this->campaigns->inWindow(),
            'now'          => $this->campaigns->now()->format('Y-m-d\TH:i'),
            'balance'      => $this->credits->balance($restaurant),
            'credit_price' => $this->credits->price(),
            'paused'       => $this->campaigns->isPaused($restaurant),
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $restaurant = $this->restaurant($request);
        $campaign = $restaurant ? $this->find($restaurant, $id) : null;
        if (!$campaign) {
            return $this->error('Campaign not found', 404);
        }

        return $this->success($this->full($campaign));
    }

    /** Save one step of a draft. A new draft is created when no id is given. */
    public function save(Request $request, ?string $id = null): JsonResponse
    {
        $restaurant = $this->restaurant($request);
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }
        if ($this->campaigns->isPaused($restaurant)) {
            return $this->error('Venyo has paused your campaigns for a review. Please contact Venyo.', 403);
        }

        if ($id) {
            $campaign = $this->find($restaurant, $id);
            if (!$campaign) {
                return $this->error('Campaign not found', 404);
            }
            if ($campaign->status !== 'draft') {
                return $this->error('Only a draft can be changed. Press "Edit" on a scheduled campaign first.', 422);
            }
        } else {
            $campaign = new Campaign(['restaurant_id' => $restaurant->id, 'status' => 'draft', 'step' => 1]);
        }

        $step = (int) $request->input('step');

        if ($step === 1) {
            $type = $request->input('audience_type');
            if ($type === 'all') {
                $campaign->fill(['audience_type' => 'all', 'saved_audience_id' => null, 'audience_name' => 'All Customers']);
            } elseif ($type === 'saved') {
                $audienceId = SavedAudience::decodeId((string) $request->input('audience_id'));
                $audience = $audienceId ? SavedAudience::where('restaurant_id', $restaurant->id)->find($audienceId) : null;
                if (!$audience) {
                    return $this->error('Choose one of your saved audiences.', 422);
                }
                $campaign->fill(['audience_type' => 'saved', 'saved_audience_id' => $audience->id, 'audience_name' => $audience->name]);
            } else {
                return $this->error('Choose an audience.', 422);
            }
        } elseif ($step === 2) {
            [$offer, $error] = $this->campaigns->cleanOffer((array) $request->input('offer', []), $restaurant);
            if ($error) {
                return $this->error($error, 422);
            }
            $campaign->fill(['offer' => $offer, 'offer_text' => $this->campaigns->offerText($offer)]);
        } elseif ($step === 3) {
            $validator = Validator::make($request->all(), [
                'name'       => 'required|string|max:120',
                'start_date' => 'required|date_format:Y-m-d',
                'end_date'   => 'required|date_format:Y-m-d',
                'days'       => 'required|array|min:1',
                'days.*'     => 'integer|min:0|max:6',
                'time_from'  => 'nullable|date_format:H:i',
                'time_to'    => 'nullable|date_format:H:i',
                'send_mode'  => 'required|in:now,later',
                'send_at'    => 'nullable|date_format:Y-m-d\TH:i',
            ]);
            if ($validator->fails()) {
                return $this->validationError($validator->errors());
            }
            $campaign->fill([
                'name'       => trim((string) $request->input('name')),
                'start_date' => $request->input('start_date'),
                'end_date'   => $request->input('end_date'),
                'days'       => array_values(array_unique(array_map('intval', (array) $request->input('days')))),
                'time_from'  => $request->input('time_from') ?: null,
                'time_to'    => $request->input('time_to') ?: null,
                'send_mode'  => $request->input('send_mode'),
                'send_at'    => $request->input('send_mode') === 'later' && $request->filled('send_at')
                    ? Carbon::createFromFormat('Y-m-d\TH:i', $request->input('send_at'), 'Africa/Cairo')
                    : null,
            ]);
            if ($campaign->start_date->lt($this->campaigns->now()->startOfDay())) {
                return $this->error('The start date is in the past.', 422);
            }
            if ($error = $this->campaigns->scheduleError($campaign)) {
                return $this->error($error, 422);
            }
        } else {
            return $this->error('Unknown step.', 422);
        }

        $campaign->step = max((int) $campaign->step, min(4, $step + 1));
        $campaign->save();

        return $this->success($this->full($campaign), 'Draft saved.');
    }

    /** The whole campaign as the builder and the details page need it. */
    protected function full(Campaign $c): array
    {
        $offer = (array) $c->offer;
        $itemIds = $offer['item_ids'] ?? [];
        $restaurantName = $c->restaurant->name_en ?? 'Your restaurant';

        $data = [
            'id'            => $c->hashed_id,
            'name'          => $c->name,
            'status'        => $c->status,
            'step'          => (int) $c->step,
            'audience_type' => $c->audience_type,
            'audience_id'   => $c->saved_audience_id ? app(\App\Services\HashidService::class)->encode((int) $c->saved_audience_id) : null,
            'audience_name' => $this->audienceName($c),
            'offer'         => $offer ? array_merge($offer, [
                'item_ids' => array_map(fn($i) => app(\App\Services\HashidService::class)->encode((int) $i), $itemIds),
            ]) : null,
            'offer_text'    => $c->offer_text,
            'offer_type'    => CampaignService::OFFER_TYPES[$offer['type'] ?? ''] ?? null,
            'start_date'    => optional($c->start_date)->format('Y-m-d'),
            'end_date'      => optional($c->end_date)->format('Y-m-d'),
            'days'          => array_map('intval', (array) $c->days),
            'time_from'     => $c->time_from ? substr($c->time_from, 0, 5) : null,
            'time_to'       => $c->time_to ? substr($c->time_to, 0, 5) : null,
            'send_mode'     => $c->send_mode,
            'send_at'       => $c->send_at ? $c->send_at->copy()->timezone('Africa/Cairo')->format('Y-m-d\TH:i') : null,
            'period'        => $this->campaigns->periodText($c),
            'days_text'     => $this->campaigns->daysText($c),
            'hours_text'    => $this->campaigns->hoursText($c),
            'hold_reason'   => $c->hold_reason,
            'launched_at'   => $c->launched_at?->toIso8601String(),
            'sending_started_at'  => $c->sending_started_at?->toIso8601String(),
            'sending_finished_at' => $c->sending_finished_at?->toIso8601String(),
        ];

        // The e-mail exactly as the diner will see it (Screens 9 and 11).
        $data['email'] = $c->offer_text ? [
            'sender'  => $restaurantName . ' via Venyo',
            'subject' => $restaurantName . ': ' . $c->offer_text,
            'heading' => $c->offer_text,
            'intro'   => 'Hi (first name), ' . $this->campaigns->introLine($offer, $restaurantName),
            'terms'   => $this->campaigns->termsLines($c),
            'photos'  => $this->campaigns->itemPhotos($offer),
            'button'  => 'Book with this offer',
            'footer'  => 'You are receiving this because you are a guest of ' . $restaurantName . ' on Venyo. The offer is given by ' . $restaurantName . ' on its own bill.',
        ] : null;

        return $data;
    }

    /** The numbers of the chosen audience (Screen 6) and of the review (Screen 9). */
    public function numbers(Request $request, string $id): JsonResponse
    {
        $restaurant = $this->restaurant($request);
        $campaign = $restaurant ? $this->find($restaurant, $id) : null;
        if (!$campaign) {
            return $this->error('Campaign not found', 404);
        }
        $this->crm->reconcile($restaurant);

        return $this->success($this->campaigns->numbers($campaign) + [
            'weekly_limit' => $this->campaigns->weeklyLimit(),
            'in_window'    => $this->campaigns->inWindow(),
            'send_at'      => $campaign->send_mode === 'later' && $campaign->send_at
                ? $campaign->send_at->copy()->timezone('Africa/Cairo')->format('l j F, g:i A')
                : ($this->campaigns->inWindow() ? 'Now' : $this->campaigns->nextWindow($this->campaigns->now())->format('l j F, g:i A')),
        ]);
    }

    /** Numbers for an audience choice before any draft exists (first visit of Screen 6). */
    public function previewAudience(Request $request): JsonResponse
    {
        $restaurant = $this->restaurant($request);
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }
        $probe = new Campaign(['restaurant_id' => $restaurant->id, 'audience_type' => $request->input('audience_type')]);
        $probe->setRelation('restaurant', $restaurant);
        if ($request->input('audience_type') === 'saved') {
            $probe->saved_audience_id = SavedAudience::decodeId((string) $request->input('audience_id'));
        }

        return $this->success($this->campaigns->numbers($probe));
    }

    public function launch(Request $request, string $id): JsonResponse
    {
        $restaurant = $this->restaurant($request);
        $campaign = $restaurant ? $this->find($restaurant, $id) : null;
        if (!$campaign) {
            return $this->error('Campaign not found', 404);
        }
        $this->crm->reconcile($restaurant);

        $error = DB::transaction(function () use ($campaign, $request) {
            $locked = Campaign::where('id', $campaign->id)->lockForUpdate()->first();
            return $this->campaigns->launch($locked, $request->boolean('honor'));
        });
        if ($error) {
            return $this->error($error, 422);
        }

        return $this->success($this->full($campaign->fresh()), 'Campaign launched.');
    }

    /** A Scheduled campaign (nothing sent yet) goes back to Draft so it can be edited. */
    public function backToDraft(Request $request, string $id): JsonResponse
    {
        $restaurant = $this->restaurant($request);
        $campaign = $restaurant ? $this->find($restaurant, $id) : null;
        if (!$campaign) {
            return $this->error('Campaign not found', 404);
        }
        $changed = Campaign::where('id', $campaign->id)->where('status', 'scheduled')
            ->update(['status' => 'draft', 'launched_at' => null, 'honor_confirmed_at' => null, 'hold_reason' => null, 'updated_at' => now()]);
        if (!$changed) {
            return $this->error('Only a scheduled campaign can be edited. After sending nothing can change.', 422);
        }

        return $this->success($this->full($campaign->fresh()), 'The campaign is a draft again.');
    }

    /** Cancel a Scheduled campaign, or delete a Draft. Nothing was sent or charged yet in both cases. */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $restaurant = $this->restaurant($request);
        $campaign = $restaurant ? $this->find($restaurant, $id) : null;
        if (!$campaign) {
            return $this->error('Campaign not found', 404);
        }
        if ($campaign->status === 'draft') {
            $campaign->delete();
            return $this->success(null, 'Draft deleted.');
        }
        $changed = Campaign::where('id', $campaign->id)->where('status', 'scheduled')
            ->update(['status' => 'cancelled', 'hold_reason' => 'Cancelled by the restaurant before sending.', 'updated_at' => now()]);
        if (!$changed) {
            return $this->error('A campaign that was already sent cannot be cancelled.', 422);
        }

        return $this->success(null, 'Campaign cancelled.');
    }

    /* ------------------------------------------------------------------ */
    /*  Screens 10 and 11: numbers and details of one campaign             */
    /* ------------------------------------------------------------------ */

    public function analytics(Request $request, string $id): JsonResponse
    {
        $restaurant = $this->restaurant($request);
        $campaign = $restaurant ? $this->find($restaurant, $id) : null;
        if (!$campaign) {
            return $this->error('Campaign not found', 404);
        }

        $stats = $this->campaigns->stats($campaign);

        $reservations = Reservation::with('user:id,name,phone')
            ->withCount('orders')
            ->where('campaign_id', $campaign->id)
            ->where('status', '!=', 'hold')
            ->orderByDesc('id')
            ->get();

        // The label of each diner who booked (New, Returning, Regular, VIP ...).
        $userIds = $reservations->pluck('user_id')->unique()->filter()->values();
        $labelsByUser = [];
        if ($userIds->isNotEmpty()) {
            foreach ($this->crm->guestQuery($restaurant)->whereIn('g.user_id', $userIds)->get() as $row) {
                $labelsByUser[$row->user_id] = $this->crm->labelsFor($row, $restaurant);
            }
        }

        $byLabel = [];
        $byDay = [];
        $bookers = [];
        foreach ($reservations as $r) {
            $counted = in_array($r->status, CampaignService::BOOKED_STATUSES, true);
            $labels = $labelsByUser[$r->user_id] ?? [];
            if ($counted) {
                $day = $r->created_at->copy()->timezone('Africa/Cairo')->format('Y-m-d');
                $byDay[$day] = ($byDay[$day] ?? 0) + 1;
                $main = collect($labels)->intersect(['new', 'returning', 'regular', 'vip'])->first() ?? 'new';
                $byLabel[$main] = ($byLabel[$main] ?? 0) + 1;
            }
            $bookers[] = [
                'name'     => $r->user->name ?? '-',
                'phone'    => $r->user->phone ?? null,   // never the e-mail
                'date'     => optional($r->reservation_date)->format('Y-m-d'),
                'time'     => $r->reservation_time,
                'guests'   => (int) $r->guests_count,
                'status'   => $r->status,
                'counted'  => $counted,
                'preorder' => ((int) $r->orders_count) > 0,
                'labels'   => $labels,
            ];
        }
        ksort($byDay);

        // Comparison with the restaurant's other campaigns.
        $others = Campaign::where('restaurant_id', $restaurant->id)->whereIn('status', ['active', 'completed'])
            ->where('id', '!=', $campaign->id)->get();
        $otherSent = 0;
        $otherBooked = 0;
        foreach ($others as $o) {
            $otherSent += CampaignRecipient::where('campaign_id', $o->id)->where('status', 'sent')->count();
            $otherBooked += Reservation::where('campaign_id', $o->id)->whereIn('status', CampaignService::BOOKED_STATUSES)->count();
        }

        return $this->success([
            'campaign'   => $this->full($campaign) + ['people' => (int) $campaign->recipients_count],
            'stats'      => $stats,
            'by_day'     => $byDay,
            'by_label'   => $byLabel,
            'bookers'    => $bookers,
            'comparison' => [
                'other_campaigns'    => $others->count(),
                'other_booking_rate' => $otherSent ? round($otherBooked / $otherSent * 100, 1) : null,
                'baseline_rate'      => 3.0,   // Venyo's reference booking rate (Boss, 10 November)
            ],
        ]);
    }
}
