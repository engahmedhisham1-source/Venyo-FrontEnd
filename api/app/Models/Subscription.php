<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Subscription extends Model
{
    use LogsActivity;
    protected $fillable = [
        'restaurant_id',
        'plan_id',
        'starts_at',
        'expires_at',
        'status',
        'expiry_warning_sent',
        'expiry_grace_notified',
        'final_notice_sent',
        'reminder_3d_after_sent_at',
        'reminder_7d_after_sent_at',
        'warning_3d_sent_at',
        'warning_1d_sent_at',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'warning_3d_sent_at' => 'datetime',
        'warning_1d_sent_at' => 'datetime',
    ];

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    /**
     * Check if the subscription is currently active right now.
     */
    public function isCurrent(): bool
    {
        return $this->status === 'active'
            && $this->starts_at
            && $this->expires_at
            && $this->starts_at->lessThanOrEqualTo(now())
            && $this->expires_at->greaterThanOrEqualTo(now());
    }

    /**
     * Check if the subscription covers a future period.
     */
    public function isFuture(): bool
    {
        return $this->status === 'active'
            && $this->starts_at
            && $this->starts_at->isFuture();
    }

    /**
     * Check if the subscription is active but has expired.
     */
    public function isPast(): bool
    {
        return $this->status === 'active'
            && $this->expires_at
            && $this->expires_at->isPast();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['restaurant_id', 'plan_id', 'starts_at', 'expires_at', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "Subscription has been {$eventName}");
    }
}
