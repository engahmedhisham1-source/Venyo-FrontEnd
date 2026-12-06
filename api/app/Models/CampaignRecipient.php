<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Release B: one diner in one campaign, with the diner's personal link token. */
class CampaignRecipient extends Model
{
    protected $fillable = [
        'campaign_id', 'restaurant_id', 'restaurant_guest_id', 'user_id', 'email', 'name', 'token', 'status',
        'attempts', 'sent_at', 'clicked_at', 'bounced_at', 'complained_at', 'unsubscribed_at', 'error',
    ];

    protected $casts = [
        'sent_at'         => 'datetime',
        'clicked_at'      => 'datetime',
        'bounced_at'      => 'datetime',
        'complained_at'   => 'datetime',
        'unsubscribed_at' => 'datetime',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(RestaurantGuest::class, 'restaurant_guest_id');
    }
}
