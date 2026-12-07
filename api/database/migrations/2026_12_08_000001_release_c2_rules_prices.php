<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Release C2 "Rules and prices" (Boss's decisions B91, B111, B112, B162, B165, B174, B180).
 *
 *  - orders.deposit_status          the diner's status that set the pre-order deposit
 *  - plans.discount_percent         discount for longer plans, set by Boss in admin
 *  - restaurants.branch_number      1 = main or only restaurant, 2 = 2nd branch, 3 = 3rd or later
 *  - promotion_templates.level      premier | promoted | featured (the mark and the place in search)
 *  - settings                       deposits per status (40, 35, 25, 10) and branch discounts (30, 50)
 *  - two new boost templates        Premier EGP 200 a day and Promoted EGP 150 a day
 *
 * Every step checks first, so running it twice (or after the SQL file) is harmless.
 * No existing money value is changed.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'deposit_status')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('deposit_status', 20)->nullable();
            });
        }

        if (!Schema::hasColumn('plans', 'discount_percent')) {
            Schema::table('plans', function (Blueprint $table) {
                $table->decimal('discount_percent', 5, 2)->default(0)->after('price');
            });
        }

        if (!Schema::hasColumn('restaurants', 'branch_number')) {
            Schema::table('restaurants', function (Blueprint $table) {
                $table->unsignedTinyInteger('branch_number')->default(1);
            });
        }

        if (!Schema::hasColumn('promotion_templates', 'level')) {
            Schema::table('promotion_templates', function (Blueprint $table) {
                $table->string('level', 20)->default('featured')->after('price_per_day');
            });
        }

        $now = now();
        $defaults = [
            'deposit_first_timer_percent' => '40',
            'deposit_returning_percent'   => '35',
            'deposit_regular_percent'     => '25',
            'deposit_vip_percent'         => '10',
            'branch_discount_2_percent'   => '30',
            'branch_discount_3_percent'   => '50',
        ];
        foreach ($defaults as $key => $value) {
            if (!DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        $templates = [
            ['level' => 'premier', 'name' => 'Premier', 'price' => 200, 'desc' => 'The home page carousel and first place in search, with the Premier mark.'],
            ['level' => 'promoted', 'name' => 'Promoted', 'price' => 150, 'desc' => 'Second place in search, with the Promoted mark.'],
        ];
        foreach ($templates as $t) {
            $exists = DB::table('promotion_templates')->where('level', $t['level'])->whereNull('deleted_at')->exists();
            if (!$exists) {
                DB::table('promotion_templates')->insert([
                    'name_en' => $t['name'],
                    'name_ar' => $t['name'],
                    'description_en' => $t['desc'],
                    'price_per_day' => $t['price'],
                    'level' => $t['level'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // The VIP audience now means 5 or more visits (B91).
        if (Schema::hasTable('saved_audiences')) {
            DB::table('saved_audiences')
                ->where('name', 'VIP')
                ->where('description', 'Guests with 7 or more visits')
                ->update(['description' => 'Guests with 5 or more visits', 'updated_at' => $now]);
        }

        \Illuminate\Support\Facades\Cache::forget('venyo_settings_map');
    }

    public function down(): void
    {
        // Money and price records are never deleted by a rollback.
    }
};
