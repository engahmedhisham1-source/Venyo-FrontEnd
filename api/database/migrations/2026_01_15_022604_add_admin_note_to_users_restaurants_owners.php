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
        if (!Schema::hasColumn('users', 'admin_note')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('admin_note')->nullable();
            });
        }

        if (!Schema::hasColumn('restaurant_owners', 'admin_note')) {
            Schema::table('restaurant_owners', function (Blueprint $table) {
                $table->text('admin_note')->nullable();
            });
        }

        if (!Schema::hasColumn('restaurants', 'admin_note')) {
            Schema::table('restaurants', function (Blueprint $table) {
                $table->text('admin_note')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('users', 'admin_note')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('admin_note');
            });
        }

        if (Schema::hasColumn('restaurant_owners', 'admin_note')) {
            Schema::table('restaurant_owners', function (Blueprint $table) {
                $table->dropColumn('admin_note');
            });
        }

        if (Schema::hasColumn('restaurants', 'admin_note')) {
            Schema::table('restaurants', function (Blueprint $table) {
                $table->dropColumn('admin_note');
            });
        }
    }
};
