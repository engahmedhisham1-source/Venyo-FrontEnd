<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

use App\Traits\HasHashedId;
use App\Traits\HasSlug;

class SubArea extends Model
{
    use HasHashedId, HasSlug;
    protected $fillable = ['area_id', 'name_en', 'name_ar', 'slug', 'is_active'];

    protected static function booted()
    {
        static::saved(fn() => \Illuminate\Support\Facades\Cache::forget('public_areas'));
        static::deleted(fn() => \Illuminate\Support\Facades\Cache::forget('public_areas'));
    }

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function restaurants(): HasMany
    {
        return $this->hasMany(Restaurant::class);
    }
}
