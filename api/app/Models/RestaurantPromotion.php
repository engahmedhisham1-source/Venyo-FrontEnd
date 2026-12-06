<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasHashedId;

class RestaurantPromotion extends Model
{
    use HasHashedId;

    protected $fillable = [
        'restaurant_id',
        'promotion_template_id',
        'start_date',
        'end_date',
        'days',
        'total_price',
        'status'
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'total_price' => 'decimal:2',
    ];

    public function restaurant()
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function template()
    {
        return $this->belongsTo(PromotionTemplate::class, 'promotion_template_id');
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class, 'restaurant_promotion_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeValidAt($query, $date)
    {
        return $query->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date);
    }
}
