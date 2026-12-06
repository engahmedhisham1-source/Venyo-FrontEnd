<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Timestamps that stop the scheduled reminder mails from going out twice.
     * They are nullable and only ever written once per reservation/subscription.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('customer_reminder_sent_at')->nullable()->after('owner_reminder_sent_at');
            $table->timestamp('review_request_sent_at')->nullable()->after('customer_reminder_sent_at');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('warning_3d_sent_at')->nullable()->after('expiry_warning_sent');
            $table->timestamp('warning_1d_sent_at')->nullable()->after('warning_3d_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['customer_reminder_sent_at', 'review_request_sent_at']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['warning_3d_sent_at', 'warning_1d_sent_at']);
        });
    }
};
