<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payout extends Model
{
    protected $fillable = [
        'order_id',
        'reservation_id',
        'restaurant_id',
        'amount',
        'issuer',
        'environment',
        'status',
        'client_reference_id',
        'transaction_id',
        'status_code',
        'status_description',
        'response',
        'attempts',
        'disbursed_at',
    ];

    protected $casts = [
        'amount' => 'float',
        'response' => 'array',
        'attempts' => 'integer',
        'disbursed_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
