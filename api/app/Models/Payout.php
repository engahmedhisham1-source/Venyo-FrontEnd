<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payout extends Model
{
    protected $fillable = [
        'payout_batch_id',
        'orders_count',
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
        'orders_count' => 'integer',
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

    /** Release C: the weekly run this line belongs to (null for the old one-order payouts). */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(PayoutBatch::class, 'payout_batch_id');
    }

    /** Release C: the orders a weekly line pays. */
    public function paidOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Order::class, 'payout_id');
    }

    /** Release E2: the paid table deposits (reservations) a weekly line pays. */
    public function paidTableDeposits(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Reservation::class, 'table_deposit_payout_id');
    }
}
