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
        // Logic moved to main create_time_slots_table migration for migrate:fresh
        /*
        Schema::table('time_slots', function (Blueprint $table) {
            $table->tinyInteger('day_of_week')->nullable()->after('restaurant_id');
            $table->integer('max_capacity')->default(10)->after('tables_count');
        });
        */
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('time_slots', function (Blueprint $table) {
            $table->dropColumn(['day_of_week', 'max_capacity']);
        });
    }
};
