<?php

namespace App\Models;

use App\Traits\HasHashedId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Release B: one marketing campaign of a restaurant (one offer e-mail to a chosen audience).
 * Statuses: draft, scheduled, active, completed, cancelled.
 */
class Campaign extends Model
{
    use HasHashedId;

    protected $fillable = [
        'restaurant_id', 'name', 'status', 'step', 'audience_type', 'saved_audience_id', 'audience_name',
        'audience_conditions', 'offer', 'offer_text', 'start_date', 'end_date', 'days', 'time_from', 'time_to',
        'send_mode', 'send_at', 'honor_confirmed_at', 'launched_at', 'sending_started_at', 'sending_finished_at',
        'recipients_count', 'credits_charged', 'credit_price', 'hold_reason',
    ];

    protected $casts = [
        'audience_conditions' => 'array',
        'offer'               => 'array',
        'days'                => 'array',
        'start_date'          => 'date',
        'end_date'            => 'date',
        'send_at'             => 'datetime',
        'honor_confirmed_at'  => 'datetime',
        'launched_at'         => 'datetime',
        'sending_started_at'  => 'datetime',
        'sending_finished_at' => 'datetime',
        'credit_price'        => 'float',
    ];

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }
}
