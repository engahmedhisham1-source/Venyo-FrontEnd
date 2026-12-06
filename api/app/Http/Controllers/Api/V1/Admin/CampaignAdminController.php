<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Campaign;
use App\Models\CreditLedger;
use App\Models\CreditPackage;
use App\Models\Lead;
use App\Models\Restaurant;
use App\Models\Setting;
use App\Services\CampaignService;
use App\Services\CreditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Release B: Venyo's own view of campaigns, credits and leads (admin dashboard only).
 */
class CampaignAdminController extends BaseController
{
    public function __construct(protected CampaignService $campaigns, protected CreditService $credits)
    {
    }

    /* ------------------------------------------------------------------ */
    /*  Numbers                                                            */
    /* ------------------------------------------------------------------ */

    public function overview(): JsonResponse
    {
        $week = now()->subDays(7);
        $month = now()->subDays(30);
        $booked = CampaignService::BOOKED_STATUSES;

        // Platform averages
        $avgParty = DB::table('reservations')->whereIn('status', $booked)->avg('guests_count');
        $avgDeclared = DB::table('restaurants')->whereNotNull('average_spend')->where('average_spend', '>', 0)->avg('average_spend');
        $avgPreorder = DB::table('orders')->where('payment_status', 'paid')->avg('total');

        // Per campaign
        $list = Campaign::with('restaurant:id,name_en')->whereIn('status', ['scheduled', 'active', 'completed'])
            ->orderByDesc('id')->limit(200)->get();
        $rows = [];
        $tot = ['sent' => 0, 'clicked' => 0, 'booked' => 0, 'campaigns' => 0, 'rate_sum' => 0.0, 'rate_n' => 0];
        foreach ($list as $c) {
            $s = in_array($c->status, ['active', 'completed'], true) ? $this->campaigns->stats($c) : null;
            if ($s) {
                $tot['sent'] += $s['sent'];
                $tot['clicked'] += $s['clicked'];
                $tot['booked'] += $s['booked'];
                $tot['campaigns']++;
                if ($s['booking_rate'] !== null) {
                    $tot['rate_sum'] += $s['booking_rate'];
                    $tot['rate_n']++;
                }
            }
            $rows[] = [
                'id'           => $c->id,
                'restaurant'   => $c->restaurant->name_en ?? ('#' . $c->restaurant_id),
                'name'         => $c->name,
                'status'       => $c->status,
                'offer'        => $c->offer_text,
                'period'       => $this->campaigns->periodText($c),
                'sent'         => $s['sent'] ?? null,
                'clicked'      => $s['clicked'] ?? null,
                'booked'       => $s['booked'] ?? null,
                'booking_rate' => $s['booking_rate'] ?? null,
                'not_delivered' => $s['not_delivered'] ?? null,
                'complaints'   => $s['complaints'] ?? null,
                'unsubscribed' => $s['unsubscribed'] ?? null,
                'credits'      => (int) $c->credits_charged,
                'hold_reason'  => $c->hold_reason,
            ];
        }

        $count = function (string $table, string $column, ?\Carbon\Carbon $since = null, ?\Closure $extra = null) {
            $q = DB::table($table)->whereNotNull($column);
            if ($since) {
                $q->where($column, '>=', $since);
            }
            if ($extra) {
                $extra($q);
            }
            return (int) $q->count();
        };
        $unsub = fn($q) => $q->where('marketing_status', 'unsubscribed');

        $topBy = function (string $column) {
            $row = DB::table('campaign_recipients')->whereNotNull($column)
                ->select('restaurant_id', DB::raw('COUNT(*) AS n'))->groupBy('restaurant_id')->orderByDesc('n')->first();
            return $row ? ['restaurant' => Restaurant::where('id', $row->restaurant_id)->value('name_en'), 'count' => (int) $row->n] : null;
        };
        $topUnsub = DB::table('restaurant_guests')->where('marketing_status', 'unsubscribed')
            ->select('restaurant_id', DB::raw('COUNT(*) AS n'))->groupBy('restaurant_id')->orderByDesc('n')->first();

        return $this->success([
            'averages' => [
                'party_size'      => $avgParty !== null ? round((float) $avgParty, 1) : null,
                'declared_spend'  => $avgDeclared !== null ? round((float) $avgDeclared, 2) : null,
                'preorder_amount' => $avgPreorder !== null ? round((float) $avgPreorder, 2) : null,
            ],
            'totals' => [
                'campaigns'        => $tot['campaigns'],
                'sent'             => $tot['sent'],
                'clicked'          => $tot['clicked'],
                'booked'           => $tot['booked'],
                'booking_rate'     => $tot['sent'] ? round($tot['booked'] / $tot['sent'] * 100, 1) : null,
                'avg_booking_rate' => $tot['rate_n'] ? round($tot['rate_sum'] / $tot['rate_n'], 1) : null,
                'baseline_rate'    => 3.0,
            ],
            'unsubscribes' => [
                'week'  => $count('restaurant_guests', 'marketing_status_at', $week, $unsub),
                'month' => $count('restaurant_guests', 'marketing_status_at', $month, $unsub),
                'total' => (int) DB::table('restaurant_guests')->where('marketing_status', 'unsubscribed')->count(),
                'top'   => $topUnsub ? ['restaurant' => Restaurant::where('id', $topUnsub->restaurant_id)->value('name_en'), 'count' => (int) $topUnsub->n] : null,
            ],
            'complaints' => [
                'week'  => $count('campaign_recipients', 'complained_at', $week),
                'month' => $count('campaign_recipients', 'complained_at', $month),
                'total' => $count('campaign_recipients', 'complained_at'),
                'top'   => $topBy('complained_at'),
            ],
            'bounces' => [
                'week'  => $count('campaign_recipients', 'bounced_at', $week),
                'month' => $count('campaign_recipients', 'bounced_at', $month),
                'total' => $count('campaign_recipients', 'bounced_at'),
                'top'   => $topBy('bounced_at'),
            ],
            'campaigns' => $rows,
            'paused' => Restaurant::whereNotNull('campaigns_paused_at')->get(['id', 'name_en', 'campaigns_paused_at', 'campaigns_paused_reason'])
                ->map(fn($r) => ['id' => $r->id, 'name' => $r->name_en, 'since' => $r->campaigns_paused_at?->toIso8601String(), 'reason' => $r->campaigns_paused_reason]),
            'balances' => DB::table('restaurants')->where(fn($q) => $q->where('credit_balance', '>', 0)->orWhereNotNull('free_credits_granted_at'))
                ->orderByDesc('credit_balance')->limit(300)->get(['id', 'name_en', 'credit_balance', 'free_credits_granted_at'])
                ->map(fn($r) => ['id' => $r->id, 'name' => $r->name_en, 'balance' => (int) $r->credit_balance, 'free_given' => (bool) $r->free_credits_granted_at]),
        ]);
    }

    /** Resume a restaurant whose campaigns were paused automatically. */
    public function resume(int $restaurantId): JsonResponse
    {
        $changed = DB::table('restaurants')->where('id', $restaurantId)->whereNotNull('campaigns_paused_at')
            ->update(['campaigns_paused_at' => null, 'campaigns_paused_reason' => null]);
        if (!$changed) {
            return $this->error('This restaurant is not paused.', 422);
        }
        // Release B1: the count of failed addresses and complaints starts again from this moment.
        Setting::setValue('campaigns_resumed_at_' . $restaurantId, now()->toDateTimeString());
        activity('campaigns')->causedBy(auth()->user())->log("Campaigns resumed for restaurant #{$restaurantId}");

        return $this->success(null, 'Campaigns resumed.');
    }

    /* ------------------------------------------------------------------ */
    /*  Settings                                                           */
    /* ------------------------------------------------------------------ */

    protected const SETTINGS = [
        // key => [default, validation rule]
        'credit_price'              => [10, 'numeric|min:0|max:100000'],
        'free_credits'              => [500, 'integer|min:0|max:1000000'],
        'alert_email'               => ['', 'nullable|email|max:190'],
        'campaign_weekly_limit'     => [0, 'integer|min:0|max:50'],
        'campaign_emails_per_diner' => [1, 'integer|min:1|max:1'],
        'campaign_autopause'        => [1, 'in:0,1'],
        'campaign_pause_bounces'    => [3, 'integer|min:0|max:100'],
        'campaign_pause_complaints' => [1, 'numeric|min:0|max:1000'],
        'crm_confirmation_emails'   => [0, 'in:0,1'],
    ];

    public function settings(): JsonResponse
    {
        $data = [];
        foreach (self::SETTINGS as $key => [$default]) {
            $data[$key] = Setting::getValue($key, $default);
        }

        // The secret word in the address Amazon SES calls. Made once, the first time this page opens.
        $token = (string) Setting::getValue('ses_webhook_token', '');
        if ($token === '') {
            $token = Str::random(40);
            Setting::setValue('ses_webhook_token', $token);
        }
        $data['ses_webhook_url'] = rtrim((string) config('app.url'), '/') . '/api/v1/webhooks/ses/' . $token;
        $data['mail_host'] = (string) config('mail.mailers.smtp.host');
        $data['mail_from'] = (string) config('mail.from.address');

        return $this->success($data);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $rules = [];
        foreach (self::SETTINGS as $key => [, $rule]) {
            $rules[$key] = $rule;
        }
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        foreach (array_keys(self::SETTINGS) as $key) {
            if (!$request->has($key)) {
                continue;
            }
            $old = (string) Setting::getValue($key, self::SETTINGS[$key][0]);
            $new = (string) ($request->input($key) ?? '');
            if ($old !== $new) {
                Setting::setValue($key, $new);
                activity('settings')->causedBy($request->user())->log("Setting {$key} changed from \"{$old}\" to \"{$new}\"");
            }
        }

        return $this->settings();
    }

    /* ------------------------------------------------------------------ */
    /*  Credit packages and manual credits                                 */
    /* ------------------------------------------------------------------ */

    public function packages(): JsonResponse
    {
        return $this->success(CreditPackage::orderBy('sort_order')->orderBy('credits')->get());
    }

    public function savePackage(Request $request, ?int $id = null): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'       => 'required|string|max:80',
            'credits'    => 'required|integer|min:1|max:10000000',
            'price'      => 'required|numeric|min:1|max:100000000',
            'is_active'  => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:100000',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $package = $id ? CreditPackage::findOrFail($id) : new CreditPackage();
        $package->fill([
            'name'       => trim((string) $request->input('name')),
            'credits'    => (int) $request->input('credits'),
            'price'      => round((float) $request->input('price'), 2),
            'is_active'  => $request->boolean('is_active', true),
            'sort_order' => (int) $request->input('sort_order', 0),
        ])->save();

        activity('credits')->causedBy($request->user())
            ->log("Credit package saved: {$package->name}, {$package->credits} credits for {$package->price} EGP");

        return $this->packages();
    }

    public function deletePackage(int $id): JsonResponse
    {
        CreditPackage::where('id', $id)->delete();
        return $this->packages();
    }

    /** Give credits to (or take credits from) one restaurant by hand. */
    public function grant(Request $request, int $restaurantId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'credits' => 'required|integer|not_in:0|min:-1000000|max:1000000',
            'note'    => 'required|string|max:200',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }
        if (!Restaurant::where('id', $restaurantId)->exists()) {
            return $this->error('Restaurant not found', 404);
        }

        $balance = $this->credits->change($restaurantId, (int) $request->input('credits'), 'admin', [
            'admin_id' => $request->user()->id,
            'note'     => $request->input('note'),
        ]);
        if ($balance === null) {
            return $this->error('The balance cannot go below zero.', 422);
        }

        activity('credits')->causedBy($request->user())
            ->log("Credits changed by {$request->input('credits')} for restaurant #{$restaurantId}: {$request->input('note')}");

        return $this->success(['balance' => $balance], 'Balance updated.');
    }

    public function ledger(int $restaurantId): JsonResponse
    {
        return $this->success(CreditLedger::where('restaurant_id', $restaurantId)->orderByDesc('id')->limit(100)->get());
    }

    /** Restaurants for the "give credits" box (name search). */
    public function restaurants(Request $request): JsonResponse
    {
        $term = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $request->input('q'))) . '%';

        return $this->success(DB::table('restaurants')->where('name_en', 'like', $term)->orderBy('name_en')->limit(20)
            ->get(['id', 'name_en', 'credit_balance'])
            ->map(fn($r) => ['id' => $r->id, 'name' => $r->name_en, 'balance' => (int) $r->credit_balance]));
    }

    /* ------------------------------------------------------------------ */
    /*  Leads and the closing rate                                         */
    /* ------------------------------------------------------------------ */

    public function leads(): JsonResponse
    {
        $leads = Lead::orderByDesc('id')->get();
        $total = $leads->count();
        $signed = $leads->where('stage', 'signed')->count();
        $lost = $leads->where('stage', 'lost')->count();

        $byStage = [];
        foreach (Lead::STAGES as $stage) {
            $byStage[$stage] = $leads->where('stage', $stage)->count();
        }

        return $this->success([
            'leads'  => $leads,
            'stages' => Lead::STAGES,
            'summary' => [
                'total'        => $total,
                'signed'       => $signed,
                'lost'         => $lost,
                'open'         => $total - $signed - $lost,
                // Closing rate = signed restaurants divided by all pitched restaurants.
                'closing_rate' => $total ? round($signed / $total * 100, 1) : null,
                'by_stage'     => $byStage,
            ],
        ]);
    }

    public function saveLead(Request $request, ?int $id = null): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'restaurant_name' => 'required|string|max:160',
            'contact_name'    => 'nullable|string|max:120',
            'phone'           => 'nullable|string|max:40',
            'area'            => 'nullable|string|max:120',
            'rep_name'        => 'nullable|string|max:120',
            'stage'           => 'required|in:' . implode(',', Lead::STAGES),
            'pitched_at'      => 'nullable|date_format:Y-m-d',
            'signed_at'       => 'nullable|date_format:Y-m-d',
            'notes'           => 'nullable|string|max:5000',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $lead = $id ? Lead::findOrFail($id) : new Lead();
        $lead->fill($request->only(['restaurant_name', 'contact_name', 'phone', 'area', 'rep_name', 'stage', 'pitched_at', 'signed_at', 'notes']));
        if ($lead->stage === 'signed' && !$lead->signed_at) {
            $lead->signed_at = now()->toDateString();
        }
        $lead->save();

        return $this->leads();
    }

    public function deleteLead(int $id): JsonResponse
    {
        Lead::where('id', $id)->delete();
        return $this->leads();
    }
}
