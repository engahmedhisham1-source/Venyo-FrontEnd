<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\HasHashedId;

class TimeSlotException extends Model
{
    use HasHashedId;

    protected $fillable = [
        'restaurant_id',
        'time_slot_id',
        'exception_date',
        'is_active',
        'access',
        // Release E2: per-date table deposit requirement (null = inherit the slot's default)
        'table_deposit_required',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'exception_date' => 'date',
        // Nullable boolean: null means "use the recurring slot's table_deposit_required"
        'table_deposit_required' => 'boolean',
    ];

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function timeSlot(): BelongsTo
    {
        return $this->belongsTo(TimeSlot::class);
    }
}
