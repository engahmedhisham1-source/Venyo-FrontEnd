<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Release C: one weekly payout run (B181, B182). Closed every Thursday at the cutoff
 * (12:00 PM Cairo) and sent at the send time (1:00 PM). One payout line per restaurant.
 */
class PayoutBatch extends Model
{
    protected $fillable = [
        'cutoff_at',
        'send_at',
        'status',
        'paused',
        'total',
        'restaurants_count',
        'sent_at',
    ];

    protected $casts = [
        'cutoff_at' => 'datetime',
        'send_at' => 'datetime',
        'sent_at' => 'datetime',
        'paused' => 'boolean',
        'total' => 'float',
        'restaurants_count' => 'integer',
    ];

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }
}
