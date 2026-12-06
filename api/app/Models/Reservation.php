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
    ];

    protected $casts = [
        'reservation_date' => 'date',
        'subscribe_newsletter' => 'boolean',
        'locked_until' => 'datetime',
        'completed_at' => 'datetime',
        'requested_at' => 'datetime',
        'owner_reminder_sent_at' => 'datetime',
        'customer_reminder_sent_at' => 'datetime',
        'review_request_sent_at' => 'datetime',
        'status_reminder_1_sent_at' => 'datetime',
        'status_reminder_2_sent_at' => 'datetime',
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
