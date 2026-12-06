<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $plans = [
            [
                'name_en' => 'Premium',
                'name_ar' => 'الباقة المميزة',
                'slug' => 'premium',
                'description_en' => 'Full access to Venyo features for your venue.',
                'description_ar' => 'وصول كامل لمميزات فينيو لمطعمك.',
                'price' => 500.00,
                'duration_days' => 30,
                'features' => ['Advanced Analytics', '15 Photos', 'Promoted Listing Included', 'Priority Support'],
                'is_promoted_included' => true,
                'is_active' => true,
                'sort_order' => 1,
            ],
        ];
        foreach ($plans as $planData) {
            Plan::updateOrCreate(['slug' => $planData['slug']], $planData);
        }

        // Optionally deactivate old plans if any
        Plan::whereNotIn('slug', ['premium'])->update(['is_active' => false]);
    }
}
