<?php

use App\Utils\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Release C6 (Boss, 12 December): one phone number, one diner account.
 * Adds users.phone_normalized (the number written one way, App\Utils\Phone) and fills it for every
 * existing diner. The index is NOT unique on purpose: two old accounts may already share a number;
 * "php artisan users:duplicate-phones" lists them for Boss. New sign-ups and profile changes are checked.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'phone_normalized')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('phone_normalized', 20)->nullable()->after('phone');
                $table->index('phone_normalized');
            });
        }

        DB::table('users')->select('id', 'phone')->orderBy('id')->chunk(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table('users')->where('id', $row->id)->update(['phone_normalized' => Phone::normalize($row->phone)]);
            }
        });
    }

    public function down(): void
    {
        // Kept: removing it would only weaken the duplicate check.
    }
};
