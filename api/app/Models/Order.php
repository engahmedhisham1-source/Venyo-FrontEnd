<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Traits\HasHashedId;

class Order extends Model
{
    use HasHashedId;

    protected $fillable = [
        'reservation_id',
        'total',
        'order_number',
        'payment_status',
        'online_amount',
        'remaining_amount',
        'venyo_commission',
        'restaurant_share',
        'paid_at',
        'payment_transaction_id',
        'refund_policy_accepted',
        'payout_id',
        'deposit_status',
        'admin_note', // Release C5: Boss's note on the ledger line
    ];

    protected $casts = [
        'paid_at' => 'datetime',
        'refund_policy_accepted' => 'boolean',
    ];

    protected static function booted()
    {
        static::creating(function ($order) {
            if (empty($order->order_number)) {
                $order->order_number = 'ORD-' . strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));
            }
        });
    }

    /**
     * Calculate and set the payment split amounts.
     *
     * A deposit (admin-configurable, see Setting::PREORDER_DEPOSIT_PERCENT) is
     * collected online at checkout; the rest is paid at the restaurant.
     * Venyo keeps its commission out of the deposit and disburses what's left
     * to the restaurant, so restaurant_share tracks the deposit, not the total.
     *
     * Release C2 (B162): the deposit depends on the diner's status at this restaurant
     * ('first_timer', 'returning', 'regular', 'vip'; see CrmService::statusOfUser()).
     * The status is stored on the order, so a later change of status or of the
     * percentages never changes an order already created.
     */
    public function calculateSplit(?string $depositStatus = null): self
    {
        $this->deposit_status = isset(Setting::DEPOSIT_BY_STATUS[$depositStatus]) ? $depositStatus : 'first_timer';

        $total = (float) $this->total;
        $isFreePeriod = config('preorder.free_period_enabled', false);

        if ($isFreePeriod) {
            // During free period, nothing is paid online
            $this->online_amount = 0;
            $this->remaining_amount = $total;
        } else {
            $this->online_amount = round($total * Setting::depositPercentFor($this->deposit_status) / 100, 2);
            // Derived from the deposit so the two halves always add up to the total.
            $this->remaining_amount = round($total - $this->online_amount, 2);
        }

        // Commission is always a share of the full order value (accrual basis).
        $this->venyo_commission = round($total * Setting::commissionPercent() / 100, 2);

        // What we actually owe the restaurant is whatever of the deposit is left
        // after commission — never more than we collected online.
        $this->restaurant_share = max(0, round($this->online_amount - $this->venyo_commission, 2));

        return $this;
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    public function isPending(): bool
    {
        return $this->payment_status === 'pending';
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** Release C5 (ledger): the weekly payout line that paid this order (payout_id; 0 means nothing to pay). */
    public function weeklyPayout(): BelongsTo
    {
        return $this->belongsTo(Payout::class, 'payout_id');
    }

    /** Release C5 (ledger): the old one-order payout, from before weekly payouts (Release C1). */
    public function legacyPayout(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Payout::class, 'order_id')->latestOfMany(); // weekly lines have no order_id
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function paymentTransaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class);
    }
}
