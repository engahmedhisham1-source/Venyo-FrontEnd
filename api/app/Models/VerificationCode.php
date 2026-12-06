<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Models\RestaurantOwner;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificationCode extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'owner_id',
        'code',
        'type',
        'expires_at',
        'used_at',
        'attempts',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    const TYPE_EMAIL_VERIFICATION = 'email_verification';
    const TYPE_PASSWORD_RESET = 'password_reset';

    const MAX_ATTEMPTS = 3;
    const EXPIRY_MINUTES = 15;

    /**
     * User relationship.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Owner relationship.
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(RestaurantOwner::class, 'owner_id');
    }

    /**
     * Scope for valid (unused, unexpired) codes.
     */
    public function scopeValid($query)
    {
        return $query->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->where('attempts', '<', self::MAX_ATTEMPTS);
    }

    /**
     * Scope by type.
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Check if code is valid.
     */
    public function isValid(): bool
    {
        return is_null($this->used_at)
            && $this->expires_at->isFuture()
            && $this->attempts < self::MAX_ATTEMPTS;
    }

    /**
     * Mark code as used.
     */
    public function markAsUsed(): void
    {
        $this->update(['used_at' => now()]);
    }

    /**
     * Increment attempts.
     */
    public function incrementAttempts(): void
    {
        $this->timestamps = false;
        $this->increment('attempts');
        $this->timestamps = true;
    }

    /**
     * Generate a new verification code for a model (User or RestaurantOwner).
     */
    public static function generateFor(User|RestaurantOwner $model, string $type): self
    {
        $column = $model instanceof User ? 'user_id' : 'owner_id';

        // Invalidate any existing codes of the same type
        self::where($column, $model->id)
            ->where('type', $type)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        // Generate new 6-digit code
        $code = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        return self::create([
            $column => $model->id,
            'code' => $code,
            'type' => $type,
            'expires_at' => now()->addMinutes(self::EXPIRY_MINUTES),
            'attempts' => 0,
        ]);
    }
}
