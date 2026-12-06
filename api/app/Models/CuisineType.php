<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

use App\Traits\HasHashedId;
use App\Traits\HasSlug;

class CuisineType extends Model
{
    use HasHashedId, HasSlug;
    protected $fillable = ['name_en', 'name_ar', 'slug', 'is_active'];

    protected static function booted()
    {
        static::saved(fn() => \Illuminate\Support\Facades\Cache::forget('public_cuisines'));
        static::deleted(fn() => \Illuminate\Support\Facades\Cache::forget('public_cuisines'));
    }

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function restaurants(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Restaurant::class, 'cuisine_restaurant', 'cuisine_type_id', 'restaurant_id');
    }
}
