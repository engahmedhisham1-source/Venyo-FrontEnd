<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Release D1, Venyo Rewards (Loyalty Final V3 + Boss's decisions B160, B169, B173):
 *  - loyalty_points   one line per points movement (earned at a completed booking, spent on a pre-order deposit)
 *  - user_vouchers    the Explorer voucher (EGP 100, once, off a pre-order deposit)
 *  - orders           what the diner used on this pre-order (points, voucher) and when it was taken
 *  - settings         the numbers Boss controls (B180)
 * Every step checks first, so running it twice is harmless.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('loyalty_points')) {
            Schema::create('loyalty_points', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->integer('points'); // + earned, - spent
                $table->string('type', 30); // booking, booking_preorder, spent, admin
                $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
                $table->string('description', 255)->nullable();
                $table->timestamps();
                $table->index(['user_id', 'created_at']);
                $table->unique(['reservation_id', 'type']); // one earning per booking
            });
        }

        if (!Schema::hasTable('user_vouchers')) {
            Schema::create('user_vouchers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('type', 30); // explorer
                $table->decimal('amount', 10, 2);
                $table->string('status', 20)->default('available'); // available, used
                $table->foreignId('used_order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->timestamp('used_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'type']); // each voucher once per diner, ever
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'points_used')) {
                $table->integer('points_used')->default(0);
                $table->decimal('points_discount', 10, 2)->default(0);
                $table->foreignId('voucher_id')->nullable();
                $table->decimal('voucher_discount', 10, 2)->default(0);
                $table->timestamp('rewards_taken_at')->nullable();
            }
        });

        $now = now();
        $defaults = [
            'points_per_booking' => '250',
            'points_per_preorder_booking' => '375',
            'points_egp_per_1000' => '100',
            'explorer_voucher_egp' => '100',
            'badge_explorer_bookings' => '3',
            'badge_gold_bookings' => '6',
            'badge_platinum_bookings' => '12',
        ];
        foreach ($defaults as $key => $value) {
            if (!DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        \Illuminate\Support\Facades\Cache::forget('venyo_settings_map');
    }

    public function down(): void
    {
        // Rewards are records; a rollback never deletes them.
    }
};
