<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A short-lived credential embedded in an outgoing email so the customer can
 * act on it (write a review, open their booking) without typing a password.
 *
 * Only the hash is stored, the same way password-reset tokens work.
 */
class LoginLink extends Model
{
    protected $fillable = ['user_id', 'token', 'purpose', 'expires_at', 'last_used_at'];

    protected $casts = [
        'expires_at'   => 'datetime',
        'last_used_at' => 'datetime',
    ];

    /** How long an emailed link keeps working. */
    public const TTL_DAYS = 14;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Issue a link for a user and return the plaintext token to put in the email.
     */
    public static function issue(User $user, string $purpose = 'review'): string
    {
        $plain = Str::random(48);

        static::create([
            'user_id'    => $user->id,
            'token'      => hash('sha256', $plain),
            'purpose'    => $purpose,
            'expires_at' => now()->addDays(self::TTL_DAYS),
        ]);

        return $plain;
    }

    /**
     * Resolve a plaintext token back to its user, or null when it is unknown,
     * expired, or belongs to a deleted account.
     */
    public static function resolve(string $plain): ?self
    {
        $link = static::with('user')
            ->where('token', hash('sha256', $plain))
            ->where('expires_at', '>', now())
            ->first();

        return $link && $link->user ? $link : null;
    }
}
