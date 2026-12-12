<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;
use Illuminate\Support\Facades\Storage;

use App\Traits\HasHashedId;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable, HasHashedId, LogsActivity;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'google_id',
        'phone',
        'birth_day',
        'birth_month',
        'password',
        'locale',
        'avatar_path',
        'is_active',
        'admin_note',
    ];

    /**
     * Release C6: keep phone_normalized (the same number written one way, see App\Utils\Phone)
     * in step with phone on every save, so "one phone number, one account" can be checked.
     */
    protected static function booted()
    {
        static::saving(function (User $user) {
            if ($user->isDirty('phone') || !$user->exists) {
                $user->phone_normalized = \App\Utils\Phone::normalize($user->phone);
            }
        });
    }

    /** Release C6: another account (not $exceptId) already using this phone number, if any. */
    public static function phoneTakenBy(?string $phone, ?int $exceptId = null): ?User
    {
        $normal = \App\Utils\Phone::normalize($phone);
        if ($normal === null) {
            return null;
        }

        return static::where('phone_normalized', $normal)
            ->when($exceptId, fn($q) => $q->where('id', '!=', $exceptId))
            ->first();
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_active' => 'boolean',
    ];

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function importantDates(): HasMany
    {
        return $this->hasMany(UserDate::class);
    }

    public function restaurant(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Restaurant::class, 'owner_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'phone', 'locale', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "User has been {$eventName}");
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path ? url(Storage::url($this->avatar_path)) : null;
    }
}
