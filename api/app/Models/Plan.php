<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = [
        'name_en', 'name_ar', 'slug', 'description_en', 'description_ar',
        'price', 'duration_days', 'features', 'is_promoted_included',
        'is_active', 'sort_order', 'discount_percent'
    ];

    protected $casts = [
        'features' => 'array',
        'is_promoted_included' => 'boolean',
        'is_active' => 'boolean',
        'discount_percent' => 'float',
    ];

    /**
     * Release C2 (B111, B112): what one restaurant pays for this plan.
     * Price, then the longer-plan discount, then the branch discount (2nd branch 30%, 3rd and later 50%,
     * set by Boss). The two discounts are applied one after the other, never added together.
     * Example: EGP 15,000 quarterly with 10% off, for a 2nd branch with 30% off: 15,000 x 0.90 x 0.70 = EGP 9,450.
     */
    public function priceFor(?Restaurant $restaurant): array
    {
        $list = round((float) $this->price, 2);
        $planDiscount = max(0.0, min(90.0, (float) ($this->discount_percent ?? 0)));
        $branchNumber = $restaurant ? max(1, (int) ($restaurant->branch_number ?? 1)) : 1;
        $branchDiscount = Setting::branchDiscountPercent($branchNumber);

        $afterPlan = round($list * (100 - $planDiscount) / 100, 2);
        $final = round($afterPlan * (100 - $branchDiscount) / 100, 2);

        return [
            'list_price'               => $list,
            'plan_discount_percent'    => $planDiscount,
            'branch_number'            => $branchNumber,
            'branch_discount_percent'  => $branchDiscount,
            'final_price'              => $final,
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
