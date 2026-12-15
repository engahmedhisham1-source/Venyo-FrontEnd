<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release E2: Table Deposit (Bxxx).
 * Adds table deposit configuration and tracking fields.
 */
return new class extends Migration {
    public function up(): void
    {
        // --- restaurants: table_deposit_amount ---
        if (!Schema::hasColumn('restaurants', 'table_deposit_amount')) {
            Schema::table('restaurants', function (Blueprint $table) {
                $table->unsignedSmallInteger('table_deposit_amount')->nullable()->after('auto_accept');
            });
        }

        // --- time_slots: table_deposit_required ---
        if (!Schema::hasColumn('time_slots', 'table_deposit_required')) {
            Schema::table('time_slots', function (Blueprint $table) {
                $table->boolean('table_deposit_required')->default(false)->after('capacity');
            });
        }

        // --- time_slot_exceptions: table_deposit_required (nullable, inherit slot default) ---
        if (!Schema::hasColumn('time_slot_exceptions', 'table_deposit_required')) {
            Schema::table('time_slot_exceptions', function (Blueprint $table) {
                $table->boolean('table_deposit_required')->nullable()->after('access');
            });
        }

        // --- reservations: table_deposit columns ---
        // table_deposit_amount: decimal 10,2, nullable
        if (!Schema::hasColumn('reservations', 'table_deposit_amount')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->decimal('table_deposit_amount', 10, 2)->nullable()->after('guests_count');
            });
        }
        // table_deposit_status: string 20, nullable, allowed: pending|paid|waived_vip|replaced_by_preorder|failed
        if (!Schema::hasColumn('reservations', 'table_deposit_status')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->string('table_deposit_status', 20)->nullable()->after('table_deposit_amount');
            });
        }
        // table_deposit_paid_at: timestamp nullable
        if (!Schema::hasColumn('reservations', 'table_deposit_paid_at')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->timestamp('table_deposit_paid_at')->nullable()->after('table_deposit_status');
            });
        }
        // table_deposit_payment_transaction_id: unsignedBigInteger nullable
        if (!Schema::hasColumn('reservations', 'table_deposit_payment_transaction_id')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->unsignedBigInteger('table_deposit_payment_transaction_id')->nullable()->after('table_deposit_paid_at');
            });
        }
        // table_deposit_payout_id: unsignedBigInteger nullable, indexed
        if (!Schema::hasColumn('reservations', 'table_deposit_payout_id')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->unsignedBigInteger('table_deposit_payout_id')->nullable()->after('table_deposit_payment_transaction_id');
                $table->index('table_deposit_payout_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['table_deposit_payout_id', 'table_deposit_payment_transaction_id', 'table_deposit_paid_at', 'table_deposit_status', 'table_deposit_amount']);
        });
        Schema::table('time_slot_exceptions', function (Blueprint $table) {
            $table->dropColumn('table_deposit_required');
        });
        Schema::table('time_slots', function (Blueprint $table) {
            $table->dropColumn('table_deposit_required');
        });
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn('table_deposit_amount');
        });
    }
};