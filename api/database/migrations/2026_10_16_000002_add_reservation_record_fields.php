<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Release 2 (reliable reservation records).
 *
 *  - canceled_by       who canceled: diner, restaurant or system (NULL = unknown/old)
 *  - acceptance_type   how it was accepted: manual (restaurant) or auto (auto-accept)
 *  - requested_at      the moment the request reached the restaurant. Used by the
 *                      10-minute answer rule, and to tell real requests from unfinished
 *                      "hold" bookings that were never submitted.
 *  - status "no_show"  new status: an accepted reservation whose diner never came.
 *
 * Also repairs old data: "completed_at" used to be filled when the diner SUBMITTED the
 * booking. Its value is copied to requested_at first, then cleared on every reservation
 * that is not really completed. From now on completed_at means "the restaurant pressed
 * Complete".
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            if (!Schema::hasColumn('reservations', 'canceled_by')) {
                $table->enum('canceled_by', ['diner', 'restaurant', 'system'])->nullable()->after('status');
            }
            if (!Schema::hasColumn('reservations', 'acceptance_type')) {
                $table->enum('acceptance_type', ['manual', 'auto'])->nullable()->after('canceled_by');
            }
            if (!Schema::hasColumn('reservations', 'requested_at')) {
                $table->timestamp('requested_at')->nullable()->after('completed_at');
            }
        });

        // Add the "no_show" status to the status list.
        DB::statement("ALTER TABLE reservations MODIFY status ENUM('hold','pending','accepted','rejected','canceled','completed','no_show') NOT NULL DEFAULT 'pending'");

        // Copy the old "submitted" time, then clear completed_at where it is not a real completion.
        DB::statement("UPDATE reservations SET requested_at = completed_at WHERE requested_at IS NULL AND completed_at IS NOT NULL");
        DB::statement("UPDATE reservations SET completed_at = NULL WHERE status <> 'completed'");
    }

    public function down(): void
    {
        DB::statement("UPDATE reservations SET status = 'canceled' WHERE status = 'no_show'");
        DB::statement("ALTER TABLE reservations MODIFY status ENUM('hold','pending','accepted','rejected','canceled','completed') NOT NULL DEFAULT 'pending'");

        Schema::table('reservations', function (Blueprint $table) {
            foreach (['canceled_by', 'acceptance_type', 'requested_at'] as $col) {
                if (Schema::hasColumn('reservations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
