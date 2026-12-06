<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasHashedId;

class PromotionTemplate extends Model
{
    use SoftDeletes, HasHashedId;

    protected $fillable = [
        'name_en',
        'name_ar',
        'description_en',
        'description_ar',
        'price_per_day',
        'is_active'
    ];

    protected $casts = [
        'price_per_day' => 'decimal:2',
        'is_active' => 'boolean'
    ];

    public function subscriptions()
    {
        return $this->hasMany(RestaurantPromotion::class, 'promotion_template_id');
    }
}
