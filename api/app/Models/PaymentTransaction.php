<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransaction extends Model
{
    protected $fillable = [
        'invoice_id',
        'restaurant_id',
        'paymob_order_id',
        'paymob_transaction_id',
        'amount',
        'currency',
        'status',
        'payment_method',
        'card_brand',
        'card_last_four',
        'failure_reason',
        'hmac_hash',
        'hmac_verified',
        'paymob_response',
        'ip_address',
        'user_agent',
        'payable_type',
        'payable_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'hmac_verified' => 'boolean',
        'paymob_response' => 'array',
    ];

    /**
     * Get the payable entity (Invoice or Order).
     */
    public function payable()
    {
        return $this->morphTo();
    }

    /**
     * Get the invoice this transaction belongs to.
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * Get the restaurant this transaction belongs to.
     */
    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    /**
     * Check if the transaction was successful.
     * Note: HMAC verification is for security logging, not payment status.
     */
    public function isSuccessful(): bool
    {
        return $this->status === 'success';
    }

    /**
     * Check if the transaction was verified via HMAC.
     */
    public function isVerified(): bool
    {
        return $this->hmac_verified === true;
    }

    /**
     * Generate a hashed ID for secure URL usage.
     */
    public function getHashedIdAttribute(): string
    {
        return base64_encode(json_encode([
            'id' => $this->id,
            'ts' => $this->created_at?->timestamp ?? time(),
        ]));
    }

    /**
     * Decode a hashed ID to get the original transaction ID.
     */
    public static function decodeHashedId(string $hashedId): ?int
    {
        try {
            $decoded = json_decode(base64_decode($hashedId), true);
            return $decoded['id'] ?? null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Mark the transaction as successful.
     */
    public function markAsSuccess(): void
    {
        $this->update(['status' => 'success']);
    }

    /**
     * Mark the transaction as failed.
     */
    public function markAsFailed(?string $reason = null): void
    {
        $this->update([
            'status' => 'failed',
            'failure_reason' => $reason,
        ]);
    }

    /**
     * Mark the transaction as processing.
     */
    public function markAsProcessing(): void
    {
        $this->update(['status' => 'processing']);
    }

    /**
     * Get a masked card number for display.
     */
    public function getMaskedCardAttribute(): ?string
    {
        if (!$this->card_last_four) {
            return null;
        }
        return '**** **** **** ' . $this->card_last_four;
    }
}
