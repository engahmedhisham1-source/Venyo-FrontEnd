<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            // Make subscription_id nullable
            $table->foreignId('subscription_id')->nullable()->change();

            // Add restaurant_promotion_id
            $table->foreignId('restaurant_promotion_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('subscription_id')->nullable(false)->change();
            $table->dropConstrainedForeignId('restaurant_promotion_id');
        });
    }
};
