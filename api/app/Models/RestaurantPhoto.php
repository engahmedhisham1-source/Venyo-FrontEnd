<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantPhoto extends Model
{
    use \App\Traits\HasHashedId;

    protected $fillable = ['restaurant_id', 'photo_path', 'sort_order'];

    public function getUrlAttribute(): ?string
    {
        return $this->photo_path ? url(\Illuminate\Support\Facades\Storage::url($this->photo_path)) : null;
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
