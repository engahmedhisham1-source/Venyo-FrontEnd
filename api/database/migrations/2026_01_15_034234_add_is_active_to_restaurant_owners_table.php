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
        Schema::table('restaurant_owners', function (Blueprint $table) {
            if (!Schema::hasColumn('restaurant_owners', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('email_verified_at');
            }
            if (!Schema::hasColumn('restaurant_owners', 'admin_note')) {
                $table->text('admin_note')->nullable()->after('is_active');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_owners', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'admin_note']);
        });
    }
};
