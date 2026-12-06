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
        // Add soft deletes to plans
        Schema::table('plans', function (Blueprint $table) {
            if (!Schema::hasColumn('plans', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        // Add soft deletes to areas
        Schema::table('areas', function (Blueprint $table) {
            if (!Schema::hasColumn('areas', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        // Add soft deletes to sub_areas
        Schema::table('sub_areas', function (Blueprint $table) {
            if (!Schema::hasColumn('sub_areas', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        // Add soft deletes to cuisine_types
        Schema::table('cuisine_types', function (Blueprint $table) {
            if (!Schema::hasColumn('cuisine_types', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        // Add soft deletes to restaurant_types
        Schema::table('restaurant_types', function (Blueprint $table) {
            if (!Schema::hasColumn('restaurant_types', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        // Add soft deletes to facilities
        Schema::table('facilities', function (Blueprint $table) {
            if (!Schema::hasColumn('facilities', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tables = ['plans', 'areas', 'sub_areas', 'cuisine_types', 'restaurant_types', 'facilities'];

        foreach ($tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'deleted_at')) {
                    $table->dropSoftDeletes();
                }
            });
        }
    }
};
