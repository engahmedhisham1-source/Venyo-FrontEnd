<?php

namespace App\Models;

use App\Traits\HasHashedId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Release A (CRM): one person as seen by ONE restaurant.
 * Visits made through Venyo are NOT stored here; they are counted from the
 * restaurant's completed reservations (see App\Services\CrmService).
 */
class RestaurantGuest extends Model
{
    use HasHashedId;

    protected $fillable = [
        'restaurant_id', 'user_id', 'name', 'phone', 'email', 'source', 'guest_import_id',
        'prior_visits', 'prior_last_visit', 'prior_spent', 'spend_adjustment',
        'birth_day', 'birth_month', 'email_status',
        'marketing_status', 'marketing_status_at', 'unsubscribe_token',
        'import_status', 'import_confirm_token', 'import_confirm_sent_at', 'import_answered_at', 'flagged_at',
    ];

    protected $casts = [
        'prior_last_visit'       => 'date',
        'prior_spent'            => 'float',
        'spend_adjustment'       => 'float',
        'marketing_status_at'    => 'datetime',
        'import_confirm_sent_at' => 'datetime',
        'import_answered_at'     => 'datetime',
        'flagged_at'             => 'datetime',
    ];

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(RestaurantGuestNote::class)->latest();
    }
}
