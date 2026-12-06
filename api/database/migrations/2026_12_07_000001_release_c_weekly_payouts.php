<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Release C: weekly payouts (Boss, 6 December, B181 and B182).
 *
 * Restaurants are no longer paid the moment a deposit is paid. Every Thursday at 12:00 PM
 * (Cairo) the week is closed into one "payout batch": one payout line per restaurant, with
 * the orders it pays. At 1:00 PM the lines are sent through Paymob Payouts.
 *
 * Every step checks first, so running it twice (or after the SQL file) is harmless.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('payout_batches')) {
            Schema::create('payout_batches', function (Blueprint $table) {
                $table->id();
                $table->dateTime('cutoff_at')->unique();        // Thursday 12:00 PM: bookings before this are included
                $table->dateTime('send_at');                    // Thursday 1:00 PM: when the lines are sent
                $table->string('status', 20)->default('frozen'); // frozen | sending | sent
                $table->boolean('paused')->default(false);      // Boss pressed "Pause this week"
                $table->decimal('total', 12, 2)->default(0);
                $table->unsignedInteger('restaurants_count')->default(0);
                $table->dateTime('sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasColumn('payouts', 'payout_batch_id')) {
            Schema::table('payouts', function (Blueprint $table) {
                $table->unsignedBigInteger('payout_batch_id')->nullable()->after('id')->index();
                $table->unsignedInteger('orders_count')->default(0)->after('amount');
            });
        }

        if (!Schema::hasColumn('orders', 'payout_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->unsignedBigInteger('payout_id')->nullable()->index();
            });
        }

        // A weekly payout line pays many orders, so it has no single order: order_id becomes optional,
        // and a line waits as "scheduled" between 12:00 PM and 1:00 PM.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE payouts MODIFY order_id BIGINT UNSIGNED NULL');
            DB::statement("ALTER TABLE payouts MODIFY status ENUM('pending','processing','success','failed','skipped','scheduled') NOT NULL DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        // Money records are never deleted by a rollback.
    }
};
