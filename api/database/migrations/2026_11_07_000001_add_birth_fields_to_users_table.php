<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release A (CRM): a diner may optionally give the DAY and MONTH of his birthday.
 * No year is stored on purpose (no age, and no question about minors).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'birth_day')) {
                $table->unsignedTinyInteger('birth_day')->nullable()->after('phone');
            }
            if (!Schema::hasColumn('users', 'birth_month')) {
                $table->unsignedTinyInteger('birth_month')->nullable()->after('birth_day');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['birth_day', 'birth_month'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
