<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release 1 (safety): time slots that already have reservations can never be
 * deleted (reservations.time_slot_id cascades on delete, so deleting such a
 * slot would erase the reservations and their pre-orders). Instead the slot
 * is "archived": hidden from booking and from the restaurant's slot list,
 * but kept so past reservations, orders and payments keep their history.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('time_slots', 'archived_at')) {
            Schema::table('time_slots', function (Blueprint $table) {
                $table->timestamp('archived_at')->nullable()->after('start_time');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('time_slots', 'archived_at')) {
            Schema::table('time_slots', function (Blueprint $table) {
                $table->dropColumn('archived_at');
            });
        }
    }
};
