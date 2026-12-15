<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use App\Traits\HasHashedId;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;
use App\Models\User;
use App\Models\Area;
use App\Models\SubArea;
use App\Models\RestaurantType;
use App\Models\CuisineType;
use App\Models\RestaurantPhoto;
use App\Models\TimeSlot;
use App\Models\Facility;
use App\Models\Subscription;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Review;
use Illuminate\Support\Facades\DB;

class Restaurant extends Model
{
    use HasHashedId, LogsActivity;

    /** Release E2: the allowed per-guest table deposit amounts (EGP); null = table deposit off. */
    public const TABLE_DEPOSIT_AMOUNTS = [50, 100, 150, 200, 300, 400, 500];

    protected $fillable = [
        'owner_id',
        'branch_number', // Release C2 (B112): 1 = main or only restaurant, 2 = 2nd branch, 3 = 3rd or later
        'ladder_treats', // Release D2: the restaurant's own treats for the 2nd, 3rd and 5th visit
        'badge_friendly', // Release D2: gives the Venyo badge perks (Loyalty Final V3 C2)
        'badge_friendly_at',
        'name_en',
        'name_ar',
        'slug',
        'description_en',
        'description_ar',
        'address',
        'phone',
        'logo_path',
        'cover_path',
        'is_active',
        'is_reservable',
        'auto_accept',
        // Release E2: per-guest table deposit amount (null = off; allowed: 50,100,150,200,300,400,500)
        'table_deposit_amount',
        'rating',
        'reviews_count',
        'opening_time',
        'closing_time',
        'slot_interval',
        'slot_capacity',
        'sub_area_id',
        'restaurant_type_id',
        'dress_code',
        'seating_options',
        'google_maps_link',
        'admin_note',
        'main_chef',
        'bank_name',
        'account_number',
        'iban',
        // Paymob payout account (disbursement of the 60% restaurant share)
        'payout_issuer',
        'payout_national_id',
        'payout_msisdn',
        'payout_full_name',
        'payout_bank_account_number',
        'payout_bank_code',
        'payout_verified',
        // Release A (CRM)
        'high_spender_amount',
        'average_spend',
        'crm_paused_at',
        'crm_flags_reviewed_at',
        'crm_defaults_seeded_at',
        // Release E1: Operations Director contact and consent
        'ops_director_name',
        'ops_director_phone',
        'ops_director_consent',
        'ops_director_consent_at',
        'ops_director_consent_text',
    ];

    protected $casts = [
        'ladder_treats' => 'array',
        'badge_friendly' => 'boolean',
        'badge_friendly_at' => 'datetime',
        'is_active' => 'boolean',
        'is_reservable' => 'boolean',
        'auto_accept' => 'boolean',
        'rating' => 'float',
        'reviews_count' => 'integer',
        'payout_verified' => 'boolean',
        'high_spender_amount' => 'float',
        'average_spend' => 'float',
        'credit_balance' => 'integer',
        'free_credits_granted_at' => 'datetime',
        'campaigns_paused_at' => 'datetime',
        'crm_paused_at' => 'datetime',
        'crm_flags_reviewed_at' => 'datetime',
        'crm_defaults_seeded_at' => 'datetime',
        'ops_director_consent' => 'boolean',
        'ops_director_consent_at' => 'datetime',
        // Release E2: table deposit amount (nullable integer); null = off
        'table_deposit_amount' => 'integer',
    ];

    /**
     * Whether the restaurant has a complete payout account (per issuer type).
     */
    public function hasPayoutAccount(): bool
    {
        if (empty($this->payout_issuer) || empty($this->payout_national_id)) {
            return false;
        }
        if (in_array($this->payout_issuer, \App\Services\PaymobPayoutService::WALLET_ISSUERS, true)) {
            return !empty($this->payout_msisdn);
        }
        if (in_array($this->payout_issuer, \App\Services\PaymobPayoutService::BANK_ISSUERS, true)) {
            return !empty($this->payout_full_name)
                && !empty($this->payout_bank_account_number)
                && !empty($this->payout_bank_code);
        }
        return false;
    }

    public function guests(): HasMany
    {
        return $this->hasMany(RestaurantGuest::class);
    }

    public function payouts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Payout::class);
    }

    protected static function booted()
    {
        $clearCaches = function () {
            \Illuminate\Support\Facades\Cache::forget('public_areas');
            \Illuminate\Support\Facades\Cache::forget('public_cuisines');
            \Illuminate\Support\Facades\Cache::forget('public_restaurant_types');
        };

        static::saved($clearCaches);
        static::deleted($clearCaches);
    }

    protected $appends = [
        'logo_url',
        'cover_photo_url',
        'hashed_id',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'name_en',
                'name_ar',
                'is_active',
                'is_reservable',
                'auto_accept'
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path
            ? url(\Illuminate\Support\Facades\Storage::url($this->logo_path))
            : null;
    }

    public function getCoverPhotoUrlAttribute(): ?string
    {
        return $this->cover_path
            ? url(\Illuminate\Support\Facades\Storage::url($this->cover_path))
            : null;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(RestaurantOwner::class, 'owner_id');
    }

    public function area(): \Illuminate\Database\Eloquent\Relations\HasOneThrough
    {
        return $this->hasOneThrough(Area::class, SubArea::class, 'id', 'id', 'sub_area_id', 'area_id');
    }

    public function subArea(): BelongsTo
    {
        return $this->belongsTo(SubArea::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(RestaurantType::class, 'restaurant_type_id');
    }

    public function cuisines(): BelongsToMany
    {
        return $this->belongsToMany(CuisineType::class, 'cuisine_restaurant', 'restaurant_id', 'cuisine_type_id')->withTimestamps();
    }

    public function photos(): HasMany
    {
        return $this->hasMany(RestaurantPhoto::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(TimeSlot::class);
    }

    public function facilities(): BelongsToMany
    {
        return $this->belongsToMany(Facility::class, 'restaurant_facility')->withTimestamps();
    }

    public function slotExceptions(): HasMany
    {
        return $this->hasMany(TimeSlotException::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Default subscription relation for eager loading compatibility.
     */
    public function subscription()
    {
        return $this->hasOne(Subscription::class)
            ->orderByRaw("CASE 
                WHEN status = 'active' THEN 1 
                WHEN status = 'hold' THEN 2 
                WHEN status = 'pending' THEN 3 
                WHEN status = 'unpaid' THEN 4 
                ELSE 5 END ASC")
            ->orderBy('id', 'desc');
    }

    /**
     * Get the currently active or hold subscription.
     */
    public function activeSubscription()
    {
        return $this->hasOne(Subscription::class)
            ->whereIn('status', ['active', 'hold'])
            ->where('expires_at', '>', now())
            ->latest('id');
    }

    /**
     * Get the pending renewal or first sub.
     */
    public function pendingSubscription()
    {
        return $this->hasOne(Subscription::class)
            ->whereIn('status', ['pending', 'unpaid'])
            ->latest('id');
    }

    /**
     * Semantic Helper: Get the subscription active RIGHT NOW.
     */
    public function getCurrentSubscription()
    {
        return $this->subscriptions
            ->filter(fn($s) => $s->isCurrent())
            ->sortBy('expires_at')
            ->first();
    }

    /**
     * Semantic Helper: Get the earliest future subscription.
     */
    public function getUpcomingSubscription()
    {
        return $this->subscriptions
            ->filter(fn($s) => $s->isFuture())
            ->sortBy('starts_at')
            ->first();
    }

    /**
     * Semantic Helper: Get the furthest coverage date.
     */
    public function getFurthestExpiry()
    {
        return $this->subscriptions
            ->where('status', 'active')
            ->max('expires_at');
    }

    /**
     * Get the best possible subscription to show as "Primary".
     * Priority: Current > Upcoming > Pending > Latest (Fallback)
     */
    public function getBestSubscription()
    {
        if ($sub = $this->getCurrentSubscription())
            return $sub;
        if ($sub = $this->getUpcomingSubscription())
            return $sub;

        return $this->subscriptions()
            ->orderByRaw("CASE 
                WHEN status = 'active' THEN 1 
                WHEN status = 'hold' THEN 2 
                WHEN status = 'pending' THEN 3 
                WHEN status = 'unpaid' THEN 4 
                ELSE 5 END ASC")
            ->orderBy('id', 'desc')
            ->first();
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function dynamicInvoices()
    {
        return Invoice::where('restaurant_id', $this->id);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(RestaurantVisit::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(RestaurantPromotion::class);
    }

    public function activePromotion()
    {
        return $this->hasOne(RestaurantPromotion::class)
            ->where('status', 'active')
            ->where('start_date', '<=', now()->toDateString())
            ->where('end_date', '>=', now()->toDateString());
    }

    public function isPromoted(): bool
    {
        return $this->activePromotion()->exists();
    }

    /**
     * Release C2 (B174): SQL giving the best paid level a restaurant holds TODAY as a number:
     * 1 Premier, 2 Promoted, 3 Featured, 9 none (PromotionTemplate::FREE_RANK). A promotion with no
     * template (made by hand in admin) counts as Featured, the only level that existed before.
     * Bindings: [today, today].
     */
    public static function boostRankSql(): string
    {
        // Release D4: Badge-friendly counts in the search order only while the restaurant has a current
        // subscription (the same rule as CRM; Subscription::isCurrent). The time is written by us, not by a user.
        $now = now()->format('Y-m-d H:i:s');
        $badgeFriendlyNow = "restaurants.badge_friendly = 1 AND EXISTS (SELECT 1 FROM subscriptions s
            WHERE s.restaurant_id = restaurants.id AND s.status = 'active'
              AND s.starts_at <= '{$now}' AND s.expires_at >= '{$now}')";

        $cases = [];
        foreach (PromotionTemplate::LEVELS as $level => $info) {
            $cases[] = "WHEN '{$level}' THEN {$info['rank']}";
        }

        return "COALESCE((SELECT MIN(CASE COALESCE(pt.level, 'featured') " . implode(' ', $cases) . " ELSE 3 END)
            FROM restaurant_promotions rp
            LEFT JOIN promotion_templates pt ON pt.id = rp.promotion_template_id
            WHERE rp.restaurant_id = restaurants.id
              AND rp.status = 'active'
              AND rp.start_date <= ?
              AND rp.end_date >= ?), CASE WHEN {$badgeFriendlyNow} THEN " . self::BADGE_FRIENDLY_RANK . " ELSE " . PromotionTemplate::FREE_RANK . " END)";
    }

    /** Release D2 (B170): Badge-friendly restaurants come after Featured and before the other free restaurants. */
    public const BADGE_FRIENDLY_RANK = 4;

    /** Release D4: true while the restaurant has a current (paid, running) subscription. One query, kept for the request. */
    public function hasCurrentSubscription(): bool
    {
        if ($this->currentSubscriptionCache === null) {
            $this->currentSubscriptionCache = $this->subscriptions()
                ->where('status', 'active')
                ->where('starts_at', '<=', now())
                ->where('expires_at', '>=', now())
                ->exists();
        }
        return $this->currentSubscriptionCache;
    }

    /** Release D4: kept per request so hasCurrentSubscription() asks the database only once. */
    protected ?bool $currentSubscriptionCache = null;

    /** Release D4: Badge-friendly is shown and gives perks only with a current subscription. */
    public function isBadgeFriendlyNow(): bool
    {
        return (bool) $this->badge_friendly && $this->hasCurrentSubscription();
    }

    /** Release C2: adds the column "boost_rank" to a restaurant query. */
    public function scopeWithBoostRank($query)
    {
        $today = now()->toDateString();

        if (is_null($query->getQuery()->columns)) {
            $query->select($query->getModel()->getTable() . '.*');
        }

        return $query->selectRaw(static::boostRankSql() . ' AS boost_rank', [$today, $today]);
    }

    /** Release C2: 'premier', 'promoted', 'featured' or null (free). */
    public function boostLevel(): ?string
    {
        $rank = $this->getAttribute('boost_rank');
        if ($rank === null) {
            $today = now()->toDateString();
            // Release D2: read from the restaurants table, because the rank also looks at badge_friendly.
            $row = \Illuminate\Support\Facades\DB::selectOne(
                'SELECT ' . static::boostRankSql() . ' AS r FROM restaurants WHERE restaurants.id = ?',
                [$today, $today, $this->id]
            );
            $rank = (int) ($row->r ?? PromotionTemplate::FREE_RANK);
        }

        return PromotionTemplate::levelForRank((int) $rank);
    }

    /**
     * Sync restaurant's promotion status after admin changes.
     * Currently a no-op since isPromoted() checks dynamically.
     * Hook for potential future caching of promotion status.
     */
    public function syncPromotionStatus(): void
    {
        // Promotion status is determined dynamically via isPromoted()
        // This method serves as a hook for future optimization if needed
    }

    /**
     * Scope to filter only promoted restaurants (with active promotions covering today).
     */
    public function scopePromoted($query)
    {
        $today = now()->toDateString();
        return $query->whereHas('promotions', function ($q) use ($today) {
            $q->where('status', 'active')
                ->where('start_date', '<=', $today)
                ->where('end_date', '>=', $today);
        });
    }

    /**
     * Centralized logic to check if a restaurant is allowed to be active.
     */
    public function canGoOnline(): bool
    {
        if ($this->admin_note)
            return false;

        return $this->getCurrentSubscription() !== null
            && $this->getProfileCompleteness()['is_complete'];
    }

    /**
     * Check if the restaurant is specifically suspended by admin.
     */
    public function isSuspended(): bool
    {
        return !empty($this->admin_note);
    }

    public function menuCategories(): HasMany
    {
        return $this->hasMany(MenuCategory::class);
    }

    public function getProfileCompleteness(): array
    {
        $missing = [];

        if (!$this->name_en)
            $missing[] = 'Name (English)';
        if (!$this->name_ar)
            $missing[] = 'Name (Arabic)';
        if (!$this->description_en)
            $missing[] = 'Description (English)';
        if (!$this->description_ar)
            $missing[] = 'Description (Arabic)';
        if (!$this->address)
            $missing[] = 'Address';
        if (!$this->phone)
            $missing[] = 'Phone Number';
        if (!$this->sub_area_id)
            $missing[] = 'City, Area & Neighborhood';
        if (!$this->restaurant_type_id)
            $missing[] = 'Restaurant Type';
        if ($this->cuisines()->count() === 0)
            $missing[] = 'At least one Cuisine Type';
        if (!$this->opening_time)
            $missing[] = 'Opening Time';
        if (!$this->closing_time)
            $missing[] = 'Closing Time';

        if (!$this->cover_path)
            $missing[] = 'A cover photo';

        if ($this->photos()->count() === 0)
            $missing[] = 'At least one gallery photo';
        if ($this->slots()->count() === 0)
            $missing[] = 'At least one time slot';
        if ($this->facilities()->count() === 0)
            $missing[] = 'At least one facility';

        if (!$this->bank_name)
            $missing[] = 'Bank Name';
        if (!$this->account_number)
            $missing[] = 'Account Number';
        if (!$this->iban)
            $missing[] = 'IBAN';

        $totalFields = 19;
        $completedCount = $totalFields - count($missing);
        $percentage = round(($completedCount / $totalFields) * 100);

        return [
            'is_complete' => empty($missing),
            'missing_items' => $missing,
            'percentage' => $percentage,
            'message' => empty($missing)
                ? 'Your profile is 100% complete!'
                : 'Please complete the following items: ' . implode(', ', $missing)
        ];
    }

    /** The last bookable slot starts this many minutes before closing (Boss, B4). */
    public const LAST_SLOT_BEFORE_CLOSING_MINUTES = 60;

    /** How many bookings ONE slot accepts per day (set by each restaurant). */
    public function slotCapacity(): int
    {
        $capacity = (int) ($this->slot_capacity ?? 0);
        return $capacity > 0 ? $capacity : 3;
    }

    /**
     * True if a slot starting at $startTime ("H:i" or "H:i:s") is inside the booking
     * window: not later than one hour before closing. Works for restaurants that close
     * after midnight (for example 12:00 to 02:00 -> last slot 01:00).
     */
    public function isWithinBookingWindow(string $startTime): bool
    {
        if (!$this->opening_time || !$this->closing_time) {
            return true;
        }

        $toMinutes = function (string $t): int {
            [$h, $m] = array_map('intval', explode(':', substr($t, 0, 5)));
            return $h * 60 + $m;
        };

        $open = $toMinutes($this->opening_time);
        $close = $toMinutes($this->closing_time);
        $slot = $toMinutes($startTime);

        $duration = (($close - $open) % 1440 + 1440) % 1440;
        if ($duration === 0) {
            $duration = 1440;
        }
        $offset = (($slot - $open) % 1440 + 1440) % 1440;

        return $offset <= $duration - self::LAST_SLOT_BEFORE_CLOSING_MINUTES;
    }

    /**
     * Generate time slots based on opening/closing hours and interval.
     */
    public function generateTimeSlots(): void
    {
        if (!$this->opening_time || !$this->closing_time) {
            return;
        }

        $start = new \DateTime($this->opening_time);
        $end = new \DateTime($this->closing_time);

        // Handle closing time on next day (e.g. 12 PM to 2 AM)
        if ($end <= $start) {
            $end->modify('+1 day');
        }

        $intervalMinutes = $this->slot_interval ?? 30;
        $interval = new \DateInterval("PT{$intervalMinutes}M");

        // Work out the wanted start times first (format H:i).
        // Release 3 (B4): the LAST slot is one hour before closing, everywhere.
        $lastStart = (clone $end)->modify('-' . self::LAST_SLOT_BEFORE_CLOSING_MINUTES . ' minutes');
        $wanted = [];
        $current = clone $start;
        while ($current <= $lastStart) {
            $wanted[] = $current->format('H:i');
            $current->add($interval);
        }

        // Opening hours shorter than the minimum window: change nothing.
        if (empty($wanted)) {
            return;
        }

        // SAFETY (Release 1): never delete a slot that has reservations.
        // Reservations are linked to slots with "cascade on delete", so deleting
        // such a slot would erase the reservations and their pre-orders.
        //  - wanted time already exists  -> keep it (same id, reservations stay)
        //  - wanted time was archived    -> bring it back
        //  - wanted time is new          -> create it
        //  - existing time not wanted    -> delete only if unused, else archive
        DB::transaction(function () use ($wanted) {
            $existing = TimeSlot::withoutGlobalScopes()
                ->where('restaurant_id', $this->id)
                ->get()
                ->keyBy(fn ($slot) => substr($slot->start_time, 0, 5));

            foreach ($wanted as $time) {
                $slot = $existing->get($time);
                if (!$slot) {
                    TimeSlot::create([
                        'restaurant_id' => $this->id,
                        'start_time' => $time,
                    ]);
                } elseif ($slot->archived_at !== null) {
                    $slot->forceFill(['archived_at' => null])->save();
                }
            }

            foreach ($existing as $time => $slot) {
                if (in_array($time, $wanted, true) || $slot->archived_at !== null) {
                    continue;
                }
                $slot->deleteOrArchive();
            }
        });
    }
}