<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Release A (CRM).
 *
 *  restaurants.high_spender_amount   the restaurant's own "High Spender" amount (default 5000 EGP)
 *  restaurants.crm_paused_at         set when the 100-flag safety rule pauses imports and campaigns
 *  restaurants.crm_flags_reviewed_at Venyo resumed the restaurant; only flags after this moment are counted
 *  restaurants.crm_defaults_seeded_at  the four ready-made audiences were created (never again)
 *  restaurant_guests                 one row per restaurant + person (a diner with a completed visit,
 *                                    or a person the manager added / imported)
 *  restaurant_guest_notes            private notes of the restaurant about a guest
 *  guest_imports                     one row per Add-Customer / file import, with the consent wording
 *  saved_audiences                   saved (dynamic) audiences of a restaurant
 *
 * Existing completed reservations are turned into guest rows at the end of "up()".
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            if (!Schema::hasColumn('restaurants', 'high_spender_amount')) {
                $table->decimal('high_spender_amount', 10, 2)->default(5000);
            }
            if (!Schema::hasColumn('restaurants', 'crm_paused_at')) {
                $table->timestamp('crm_paused_at')->nullable();
            }
            if (!Schema::hasColumn('restaurants', 'crm_flags_reviewed_at')) {
                $table->timestamp('crm_flags_reviewed_at')->nullable();
            }
            if (!Schema::hasColumn('restaurants', 'crm_defaults_seeded_at')) {
                $table->timestamp('crm_defaults_seeded_at')->nullable();
            }
        });

        if (!Schema::hasTable('guest_imports')) {
            Schema::create('guest_imports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
                $table->string('kind', 20)->default('file');          // file | single
                $table->string('file_name')->nullable();
                $table->unsignedInteger('rows_total')->default(0);
                $table->unsignedInteger('rows_added')->default(0);
                $table->unsignedInteger('rows_skipped')->default(0);
                $table->text('consent_text');                         // the exact wording the manager ticked
                $table->timestamp('consent_at');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('restaurant_guests')) {
            Schema::create('restaurant_guests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('name');
                $table->string('phone', 40)->nullable();
                $table->string('email')->nullable();
                $table->enum('source', ['venyo', 'manual', 'import'])->default('venyo');
                $table->foreignId('guest_import_id')->nullable()->constrained('guest_imports')->nullOnDelete();

                // Visits that happened before the restaurant joined Venyo (entered by the manager).
                $table->unsignedInteger('prior_visits')->default(0);
                $table->date('prior_last_visit')->nullable();
                $table->decimal('prior_spent', 12, 2)->default(0);
                // Manager's edit of the Total Spent, stored as a difference (+ or -).
                $table->decimal('spend_adjustment', 12, 2)->default(0);

                // Birthday for people who are not Venyo users (imported / added by hand).
                $table->unsignedTinyInteger('birth_day')->nullable();
                $table->unsignedTinyInteger('birth_month')->nullable();

                // Marketing consent record (NULL status = never answered).
                $table->enum('marketing_status', ['subscribed', 'unsubscribed'])->nullable();
                $table->timestamp('marketing_status_at')->nullable();
                $table->string('unsubscribe_token', 64)->unique();

                // Imported people must confirm "Yes, I've dined there".
                $table->enum('import_status', ['pending', 'confirmed', 'never_dined', 'bounced'])->nullable();
                $table->string('import_confirm_token', 64)->nullable()->unique();
                $table->timestamp('import_confirm_sent_at')->nullable();
                $table->timestamp('import_answered_at')->nullable();
                $table->timestamp('flagged_at')->nullable();

                $table->timestamps();

                $table->unique(['restaurant_id', 'user_id']);
                $table->index(['restaurant_id', 'email']);
                $table->index(['restaurant_id', 'phone']);
            });
        }

        if (!Schema::hasTable('restaurant_guest_notes')) {
            Schema::create('restaurant_guest_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('restaurant_guest_id')->constrained('restaurant_guests')->cascadeOnDelete();
                $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
                $table->text('body');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('saved_audiences')) {
            Schema::create('saved_audiences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->string('description', 500)->nullable();
                $table->json('conditions');
                $table->timestamps();
            });
        }

        // Backfill: every diner who already has a completed reservation becomes a guest.
        $rows = DB::table('reservations')
            ->join('users', 'users.id', '=', 'reservations.user_id')
            ->where('reservations.status', 'completed')
            ->select('reservations.restaurant_id', 'reservations.user_id', 'users.name', 'users.phone', 'users.email')
            ->distinct()
            ->get();

        $now = now();
        foreach ($rows as $r) {
            $exists = DB::table('restaurant_guests')
                ->where('restaurant_id', $r->restaurant_id)
                ->where('user_id', $r->user_id)
                ->exists();
            if ($exists) {
                continue;
            }
            $subscribed = DB::table('reservations')
                ->where('restaurant_id', $r->restaurant_id)
                ->where('user_id', $r->user_id)
                ->where('subscribe_newsletter', true)
                ->orderBy('id')
                ->value('created_at');

            DB::table('restaurant_guests')->insert([
                'restaurant_id'       => $r->restaurant_id,
                'user_id'             => $r->user_id,
                'name'                => $r->name,
                'phone'               => $r->phone,
                'email'               => $r->email,
                'source'              => 'venyo',
                'marketing_status'    => $subscribed ? 'subscribed' : null,
                'marketing_status_at' => $subscribed ?: null,
                'unsubscribe_token'   => Str::random(40),
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_audiences');
        Schema::dropIfExists('restaurant_guest_notes');
        Schema::dropIfExists('restaurant_guests');
        Schema::dropIfExists('guest_imports');

        Schema::table('restaurants', function (Blueprint $table) {
            foreach (['high_spender_amount', 'crm_paused_at', 'crm_flags_reviewed_at', 'crm_defaults_seeded_at'] as $col) {
                if (Schema::hasColumn('restaurants', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
