<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

use App\Traits\HasHashedId;

class Reservation extends Model
{
    use HasHashedId, LogsActivity;
    protected $fillable = [
        'user_id',
        'restaurant_id',
        'time_slot_id',
        'reservation_date',
        'reservation_time',
        'guests_count',
        // Release E2: table deposit
        'table_deposit_amount',
        'table_deposit_status',
        'table_deposit_paid_at',
        'table_deposit_payment_transaction_id',
        'table_deposit_payout_id',
        'occasion',
        'instagram_handle',
        'special_request',
        'visit_frequency',
        'favorite_table',
        'subscribe_newsletter',
        'status',
        'locked_until',
        'completed_at',
        'requested_at',
        'canceled_by',
        'acceptance_type',
        'dietary_preferences',
        'allergies',
        'owner_reminder_sent_at',
        'customer_reminder_sent_at',
        'review_request_sent_at',
        'status_reminder_1_sent_at',
        'status_reminder_2_sent_at',
        'campaign_id',
        'campaign_recipient_id',
        'auto_completed_at',
        'status_corrected_at',
        'closing_reminder_sent_at',
        'next_day_reminder_sent_at',
    ];

    protected $casts = [
        'reservation_date' => 'date',
        'subscribe_newsletter' => 'boolean',
        // Release E2: table deposit
        'table_deposit_amount' => 'decimal:2',
        'table_deposit_paid_at' => 'datetime',
        'table_deposit_payment_transaction_id' => 'integer',
        'table_deposit_payout_id' => 'integer',
        'locked_until' => 'datetime',
        'completed_at' => 'datetime',
        'requested_at' => 'datetime',
        'owner_reminder_sent_at' => 'datetime',
        'customer_reminder_sent_at' => 'datetime',
        'review_request_sent_at' => 'datetime',
        'status_reminder_1_sent_at' => 'datetime',
        'status_reminder_2_sent_at' => 'datetime',
        'auto_completed_at' => 'datetime',
        'status_corrected_at' => 'datetime',
        'closing_reminder_sent_at' => 'datetime',
        'next_day_reminder_sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    /**
     * Atomically move this reservation to $to, but ONLY if its status in the
     * database right now is one of $from.
     *
     * Release 1 (safety): "Accept" and the automatic cancel used to read the
     * status first and write second, so both could win at the same moment.
     * Here the row is locked, re-read, checked and written in one step, so
     * only one of them can succeed. Returns true if the change was made.
     * On success this object is refreshed to the new values.
     */
    public function transitionStatus(array $from, string $to, array $extra = []): bool
    {
        $changed = \Illuminate\Support\Facades\DB::transaction(function () use ($from, $to, $extra) {
            $locked = static::query()->whereKey($this->getKey())->lockForUpdate()->first();

            if (!$locked || !in_array($locked->status, $from, true)) {
                return false;
            }

            $locked->update(array_merge($extra, ['status' => $to]));
            return true;
        });

        $this->refresh();

        return $changed;
    }

    /**
     * Only reservations that were really submitted to the restaurant.
     * Excludes unfinished "hold" bookings (and holds that expired and were
     * marked canceled), which were never requests and must not be counted.
     */
    public function scopeSubmitted($query)
    {
        return $query->whereNotNull('requested_at');
    }

    /** Release E1: the booking date and time in the restaurant's wall clock (Africa/Cairo). */
    public function bookingDateTime(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse(
            $this->reservation_date->format('Y-m-d') . ' ' . $this->reservation_time,
            'Africa/Cairo'
        );
    }

    /** Release E1: past-time accepted bookings (the open bookings the host must close). */
    public function scopeOpenPast($query, ?\Carbon\Carbon $now = null)
    {
        $now = $now ?: now('Africa/Cairo');

        return $query->where('status', 'accepted')
            ->whereRaw("CONCAT(reservation_date, ' ', reservation_time) <= ?", [$now->format('Y-m-d H:i:s')]);
    }

    /**
     * Release E1: diner reliability across ALL Venyo reservations for this user.
     * Only completed, diner-canceled and no-show bookings count. System and
     * restaurant cancellations are excluded. The percentage shows at 3+ bookings.
     */
    public static function reliabilityFor(int $userId): array
    {
        $rows = static::where('user_id', $userId)
            ->where(function ($q) {
                $q->where('status', 'completed')
                    ->orWhere('status', 'no_show')
                    ->orWhere(function ($sq) {
                        $sq->where('status', 'canceled')->where('canceled_by', 'diner');
                    });
            })
            ->get(['status', 'canceled_by']);

        $completed = $rows->where('status', 'completed')->count();
        $dinerCanceled = $rows->filter(fn ($r) => $r->status === 'canceled' && $r->canceled_by === 'diner')->count();
        $noShow = $rows->where('status', 'no_show')->count();
        $total = $completed + $dinerCanceled + $noShow;
        $show = $total >= 3;

        return [
            'completed_count' => $completed,
            'diner_canceled_count' => $dinerCanceled,
            'no_show_count' => $noShow,
            'total_finalized' => $total,
            'show_percentage' => $show,
            'reliability_percent' => $show ? (int) round(($completed / $total) * 100) : null,
        ];
    }

    /** Release B: the campaign whose personal link this booking came from (the campaign tag). */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function timeSlot(): BelongsTo
    {
        // Archived slots must still load, so old reservations keep their time.
        return $this->belongsTo(TimeSlot::class)->withoutGlobalScopes();
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function customerReview(): HasOne
    {
        return $this->hasOne(CustomerReview::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Release E2: the weekly payout line that pays this booking's table deposit. */
    public function tableDepositPayout(): BelongsTo
    {
        return $this->belongsTo(Payout::class, 'table_deposit_payout_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'status',
                'reservation_date',
                'reservation_time',
                'guests_count',
                'occasion',
                'special_request',
                'dietary_preferences',
                'allergies'
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "Reservation has been {$eventName}");
    }
}
