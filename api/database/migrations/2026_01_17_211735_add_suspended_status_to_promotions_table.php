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
        Schema::table('restaurant_promotions', function (Blueprint $table) {
            $table->enum('status', ['pending_payment', 'active', 'expired', 'canceled', 'suspended'])
                ->default('pending_payment')
                ->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_promotions', function (Blueprint $table) {
            //
        });
    }
};
