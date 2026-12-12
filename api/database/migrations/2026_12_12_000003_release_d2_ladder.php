<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release D2 (Loyalty Final V3 A1-A5 and C2):
 *  - restaurants.ladder_treats   the restaurant's own treats for the 2nd, 3rd and 5th visit (empty = the defaults)
 *  - restaurants.badge_friendly  the restaurant gives the badge perks; it gets the "Badge-friendly" mark and a
 *                                higher place in search (after Featured, B170)
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            if (!Schema::hasColumn('restaurants', 'ladder_treats')) {
                $table->json('ladder_treats')->nullable();
            }
            if (!Schema::hasColumn('restaurants', 'badge_friendly')) {
                $table->boolean('badge_friendly')->default(false);
                $table->timestamp('badge_friendly_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Kept: the restaurants' own choices.
    }
};
