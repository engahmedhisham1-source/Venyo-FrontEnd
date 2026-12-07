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
        'is_active',
        'level',
    ];

    /**
     * Release C2 (B174): the paid visibility levels, best first. Each level shows its own mark
     * on the restaurant card. Search order: Premier, Promoted, Featured, then the free restaurants.
     */
    public const LEVELS = [
        'premier'  => ['rank' => 1, 'mark' => 'Premier'],
        'promoted' => ['rank' => 2, 'mark' => 'Promoted'],
        'featured' => ['rank' => 3, 'mark' => 'Featured'],
    ];

    /** Rank of a restaurant with no paid level (free restaurants come last). */
    public const FREE_RANK = 9;

    public static function levelForRank(?int $rank): ?string
    {
        foreach (self::LEVELS as $level => $info) {
            if ($info['rank'] === $rank) {
                return $level;
            }
        }

        return null;
    }

    protected $casts = [
        'price_per_day' => 'decimal:2',
        'is_active' => 'boolean'
    ];

    public function subscriptions()
    {
        return $this->hasMany(RestaurantPromotion::class, 'promotion_template_id');
    }
}
