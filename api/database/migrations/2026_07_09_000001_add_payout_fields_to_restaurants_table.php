<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            // Payout account (where Venyo disburses the restaurant's 60% share).
            $table->string('payout_issuer')->nullable()->after('is_active');
            // vodafone | etisalat | orange | bank_wallet | bank_card | instant_bank
            $table->string('payout_national_id')->nullable()->after('payout_issuer');
            $table->string('payout_msisdn')->nullable()->after('payout_national_id');       // wallets
            $table->string('payout_full_name')->nullable()->after('payout_msisdn');          // bank
            $table->string('payout_bank_account_number')->nullable()->after('payout_full_name'); // card/account/IBAN
            $table->string('payout_bank_code')->nullable()->after('payout_bank_account_number');
            $table->boolean('payout_verified')->default(false)->after('payout_bank_code');
        });
    }

    public function down(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn([
                'payout_issuer',
                'payout_national_id',
                'payout_msisdn',
                'payout_full_name',
                'payout_bank_account_number',
                'payout_bank_code',
                'payout_verified',
            ]);
        });
    }
};
