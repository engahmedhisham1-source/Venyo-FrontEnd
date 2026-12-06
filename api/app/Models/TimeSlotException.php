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
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'exception_date' => 'date'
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
