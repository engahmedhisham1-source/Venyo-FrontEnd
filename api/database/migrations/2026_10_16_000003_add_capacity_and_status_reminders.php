<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Release 3.
 *  - restaurants.slot_capacity: how many bookings ONE time slot accepts per day.
 *    Everyone starts at 3 (Boss, 16 Oct), new and existing restaurants alike.
 *    Each restaurant can change its own number on the Time Slots page.
 *  - reservations.status_reminder_1_sent_at / status_reminder_2_sent_at: remember which
 *    "please close this reservation" reminders (1 hour and 3 hours after the
 *    reservation time) were already sent, so none is sent twice.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('restaurants', 'slot_capacity')) {
            Schema::table('restaurants', function (Blueprint $table) {
                $table->unsignedSmallInteger('slot_capacity')->default(3);
            });
        }

        Schema::table('reservations', function (Blueprint $table) {
            if (!Schema::hasColumn('reservations', 'status_reminder_1_sent_at')) {
                $table->timestamp('status_reminder_1_sent_at')->nullable();
            }
            if (!Schema::hasColumn('reservations', 'status_reminder_2_sent_at')) {
                $table->timestamp('status_reminder_2_sent_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            foreach (['status_reminder_1_sent_at', 'status_reminder_2_sent_at'] as $col) {
                if (Schema::hasColumn('reservations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
        if (Schema::hasColumn('restaurants', 'slot_capacity')) {
            Schema::table('restaurants', function (Blueprint $table) {
                $table->dropColumn('slot_capacity');
            });
        }
    }
};
