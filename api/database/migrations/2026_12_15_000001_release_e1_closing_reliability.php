<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release E1: closing reliability.
 *  - restaurants: Operations Director contact and consent fields.
 *  - reservations: 48-hour auto-complete, 7-day correction window, closing reminders.
 * Every step checks first, so running it twice is harmless.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            if (!Schema::hasColumn('restaurants', 'ops_director_name')) {
                $table->string('ops_director_name', 120)->nullable();
            }
            if (!Schema::hasColumn('restaurants', 'ops_director_phone')) {
                $table->string('ops_director_phone', 40)->nullable();
            }
            if (!Schema::hasColumn('restaurants', 'ops_director_consent')) {
                $table->boolean('ops_director_consent')->default(false);
            }
            if (!Schema::hasColumn('restaurants', 'ops_director_consent_at')) {
                $table->timestamp('ops_director_consent_at')->nullable();
            }
            if (!Schema::hasColumn('restaurants', 'ops_director_consent_text')) {
                $table->string('ops_director_consent_text', 500)->nullable();
            }
        });

        Schema::table('reservations', function (Blueprint $table) {
            if (!Schema::hasColumn('reservations', 'auto_completed_at')) {
                $table->timestamp('auto_completed_at')->nullable();
            }
            if (!Schema::hasColumn('reservations', 'status_corrected_at')) {
                $table->timestamp('status_corrected_at')->nullable();
            }
            if (!Schema::hasColumn('reservations', 'closing_reminder_sent_at')) {
                $table->timestamp('closing_reminder_sent_at')->nullable();
            }
            if (!Schema::hasColumn('reservations', 'next_day_reminder_sent_at')) {
                $table->timestamp('next_day_reminder_sent_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            foreach (['auto_completed_at', 'status_corrected_at', 'closing_reminder_sent_at', 'next_day_reminder_sent_at'] as $col) {
                if (Schema::hasColumn('reservations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('restaurants', function (Blueprint $table) {
            foreach (['ops_director_name', 'ops_director_phone', 'ops_director_consent', 'ops_director_consent_at', 'ops_director_consent_text'] as $col) {
                if (Schema::hasColumn('restaurants', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
