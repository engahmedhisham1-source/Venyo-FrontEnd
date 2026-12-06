<?php

namespace Database\Seeders;

use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Models\RestaurantOwner;
use App\Models\Review;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Admin;
use App\Models\PromotionTemplate;
use App\Models\RestaurantPromotion;
use App\Models\Favorite;
use App\Models\MenuItem;
use App\Models\MenuCategory;
use App\Models\RestaurantPhoto;
use App\Models\TimeSlot;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TestDataSeeder extends Seeder
{
    public function run(): void
    {
        // SAFETY (Release 1): this seeder WIPES restaurants, users, reservations,
        // subscriptions and more. It must never run on the live website.
        if (app()->environment('production')) {
            $this->command->error('TestDataSeeder refused: APP_ENV is production. Nothing was changed.');
            return;
        }

        // ============ CLEANUP ============
        $this->command->warn('Cleaning up old records...');

        // Order matters due to foreign keys if they are not all cascade
        Review::query()->delete();
        Reservation::query()->delete();
        Invoice::query()->delete();
        RestaurantPromotion::query()->delete();
        Subscription::query()->delete();
        Favorite::query()->delete();
        MenuItem::query()->delete();
        MenuCategory::query()->delete();
        RestaurantPhoto::query()->delete();
        TimeSlot::query()->delete();
        Restaurant::query()->delete();
        RestaurantOwner::query()->delete();
        User::query()->delete();

        // ============ ADMIN USER ============
        // No password is stored in the code. Set SEED_ADMIN_PASSWORD in the local .env
        // to choose one, otherwise a random one is generated and printed once.
        $adminPassword = env('SEED_ADMIN_PASSWORD') ?: \Illuminate\Support\Str::random(16);
        Admin::updateOrCreate(
            ['email' => 'support@venyo.site'],
            [
                'name' => 'Venyo Admin',
                'password' => Hash::make($adminPassword),
            ]
        );
        $this->command->info('Admin: support@venyo.site / ' . $adminPassword . '  (test copy only; shown once)');

        $this->seedPromotionTemplates();
    }

    private function seedPromotionTemplates(): void
    {
        $this->command->info('Seeding Promotion Templates...');

        $templates = [
            [
                'name_en' => 'Gold Visibility',
                'name_ar' => 'التواجد الذهبي',
                'description_en' => 'Feature your restaurant on the home page and at the top of search results.',
                'description_ar' => 'اجعل مطعمك يظهر في الصفحة الرئيسية وفي أعلى نتائج البحث.',
                'price_per_day' => 100.00,
                'is_active' => true,
            ]
        ];

        foreach ($templates as $data) {
            PromotionTemplate::updateOrCreate(['name_en' => $data['name_en']], $data);
        }
    }
}
