<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

use App\Traits\HasHashedId;
use App\Traits\HasSlug;

class RestaurantType extends Model
{
    use HasHashedId, HasSlug;
    protected $fillable = ['name_en', 'name_ar', 'slug'];

    protected static function booted()
    {
        static::saved(fn() => \Illuminate\Support\Facades\Cache::forget('public_restaurant_types'));
        static::deleted(fn() => \Illuminate\Support\Facades\Cache::forget('public_restaurant_types'));
    }

    public function restaurants(): HasMany
    {
        return $this->hasMany(Restaurant::class);
    }
}
