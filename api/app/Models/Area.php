<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

use App\Traits\HasHashedId;
use App\Traits\HasSlug;

class Area extends Model
{
    use HasHashedId, HasSlug;
    protected $fillable = ['name_en', 'name_ar', 'slug', 'is_active'];

    protected static function booted()
    {
        static::saved(fn() => \Illuminate\Support\Facades\Cache::forget('public_areas'));
        static::deleted(fn() => \Illuminate\Support\Facades\Cache::forget('public_areas'));
    }

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function subAreas(): HasMany
    {
        return $this->hasMany(SubArea::class);
    }

    public function restaurants(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(Restaurant::class, SubArea::class);
    }
}
