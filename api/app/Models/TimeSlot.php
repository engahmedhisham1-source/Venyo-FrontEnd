<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

use App\Traits\HasHashedId;

class TimeSlot extends Model
{
    use HasHashedId;

    /** Max reservations allowed for a single slot on a single calendar day. */
    public const MAX_BOOKINGS_PER_DAY = 3;

    /** Statuses that consume a booking slot toward the daily cap. */
    public const CAPACITY_STATUSES = ['hold', 'pending', 'accepted', 'completed'];

    protected $fillable = ['restaurant_id', 'start_time', 'archived_at', 'capacity', 'table_deposit_required'];

    protected $casts = [
        'archived_at' => 'datetime',
        // Release E2: whether this recurring time slot requires a table deposit
        'table_deposit_required' => 'boolean',
    ];

    /**
     * Archived slots (kept only because they have reservation history)
     * are hidden everywhere by default. Use withoutGlobalScopes() to see them.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('not_archived', function ($query) {
            $query->whereNull($query->getModel()->getTable() . '.archived_at');
        });

        // Safety net: a slot that has reservations must never be hard-deleted,
        // because the database would cascade-delete those reservations.
        static::deleting(function (TimeSlot $slot) {
            if ($slot->hasReservations()) {
                throw new \LogicException(
                    'Time slot #' . $slot->id . ' has reservations and cannot be deleted. Archive it instead.'
                );
            }
        });
    }

    /** True if ANY reservation (any status, any date) uses this slot. */
    public function hasReservations(): bool
    {
        return Reservation::where('time_slot_id', $this->id)->exists();
    }

    /**
     * Remove the slot if nothing uses it, otherwise archive it.
     * Returns 'deleted' or 'archived'.
     */
    public function deleteOrArchive(): string
    {
        if ($this->hasReservations()) {
            $this->forceFill(['archived_at' => now()])->save();
            return 'archived';
        }

        $this->delete();
        return 'deleted';
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
