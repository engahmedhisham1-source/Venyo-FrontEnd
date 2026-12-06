<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Release B: campaigns, credits, slot access, subscription reminders, leads.
 * Every step checks first, so running it twice (or after the SQL file) is harmless.
 */
return new class extends Migration {
    public function up(): void
    {
        $add = function (string $table, string $column, \Closure $definition) {
            if (!Schema::hasColumn($table, $column)) {
                Schema::table($table, $definition);
            }
        };

        // Restaurants: average spend per guest, credit balance, campaign pause.
        $add('restaurants', 'average_spend', fn(Blueprint $t) => $t->decimal('average_spend', 10, 2)->nullable());
        $add('restaurants', 'credit_balance', fn(Blueprint $t) => $t->integer('credit_balance')->default(0));
        $add('restaurants', 'free_credits_granted_at', fn(Blueprint $t) => $t->timestamp('free_credits_granted_at')->nullable());
        $add('restaurants', 'campaigns_paused_at', fn(Blueprint $t) => $t->timestamp('campaigns_paused_at')->nullable());
        $add('restaurants', 'campaigns_paused_reason', fn(Blueprint $t) => $t->string('campaigns_paused_reason', 255)->nullable());

        // Guests: result of the e-mail checks (NULL = fine; invalid, bounced, complained).
        $add('restaurant_guests', 'email_status', fn(Blueprint $t) => $t->string('email_status', 20)->nullable());

        // Slots: own capacity per slot (NULL = the restaurant's number) and three choices per date.
        $add('time_slots', 'capacity', fn(Blueprint $t) => $t->unsignedSmallInteger('capacity')->nullable());
        $add('time_slot_exceptions', 'access', fn(Blueprint $t) => $t->string('access', 12)->nullable());

        // Invoices: a credit top-up invoice carries the number of credits it buys.
        $add('invoices', 'credits', fn(Blueprint $t) => $t->unsignedInteger('credits')->nullable());

        // Subscriptions: reminders 3 and 7 days after the end, only when not renewed.
        $add('subscriptions', 'reminder_3d_after_sent_at', fn(Blueprint $t) => $t->timestamp('reminder_3d_after_sent_at')->nullable());
        $add('subscriptions', 'reminder_7d_after_sent_at', fn(Blueprint $t) => $t->timestamp('reminder_7d_after_sent_at')->nullable());

        // Reservations: the campaign tag.
        $add('reservations', 'campaign_id', fn(Blueprint $t) => $t->unsignedBigInteger('campaign_id')->nullable()->index());
        $add('reservations', 'campaign_recipient_id', fn(Blueprint $t) => $t->unsignedBigInteger('campaign_recipient_id')->nullable()->index());

        if (!Schema::hasTable('credit_packages')) {
            Schema::create('credit_packages', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80);
                $table->unsignedInteger('credits');
                $table->decimal('price', 10, 2);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('credit_ledger')) {
            Schema::create('credit_ledger', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('restaurant_id')->index();
                $table->integer('delta');
                $table->integer('balance_after');
                $table->string('reason', 30);
                $table->unsignedBigInteger('campaign_id')->nullable()->index();
                $table->unsignedBigInteger('invoice_id')->nullable()->index();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->string('note', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('campaigns')) {
            Schema::create('campaigns', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('restaurant_id')->index();
                $table->string('name', 120)->nullable();
                $table->string('status', 20)->default('draft')->index();
                $table->unsignedTinyInteger('step')->default(1);
                $table->string('audience_type', 10)->nullable();
                $table->unsignedBigInteger('saved_audience_id')->nullable();
                $table->string('audience_name', 120)->nullable();
                $table->text('audience_conditions')->nullable();
                $table->text('offer')->nullable();
                $table->string('offer_text', 255)->nullable();
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->string('days', 30)->nullable();
                $table->time('time_from')->nullable();
                $table->time('time_to')->nullable();
                $table->string('send_mode', 10)->nullable();
                $table->dateTime('send_at')->nullable();
                $table->timestamp('honor_confirmed_at')->nullable();
                $table->timestamp('launched_at')->nullable();
                $table->timestamp('sending_started_at')->nullable();
                $table->timestamp('sending_finished_at')->nullable();
                $table->unsignedInteger('recipients_count')->default(0);
                $table->unsignedInteger('credits_charged')->default(0);
                $table->decimal('credit_price', 8, 2)->nullable();
                $table->string('hold_reason', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('campaign_recipients')) {
            Schema::create('campaign_recipients', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('campaign_id');
                $table->unsignedBigInteger('restaurant_id')->index();
                $table->unsignedBigInteger('restaurant_guest_id');
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('email', 191)->index();
                $table->string('name', 191)->nullable();
                $table->string('token', 64)->unique();
                $table->string('status', 12)->default('queued');
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('clicked_at')->nullable();
                $table->timestamp('bounced_at')->nullable();
                $table->timestamp('complained_at')->nullable();
                $table->timestamp('unsubscribed_at')->nullable();
                $table->string('error', 255)->nullable();
                $table->timestamps();
                $table->unique(['campaign_id', 'restaurant_guest_id']);
                $table->index(['campaign_id', 'status']);
            });
        }

        if (!Schema::hasTable('leads')) {
            Schema::create('leads', function (Blueprint $table) {
                $table->id();
                $table->string('restaurant_name', 160);
                $table->string('contact_name', 120)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('area', 120)->nullable();
                $table->string('rep_name', 120)->nullable();
                $table->string('stage', 20)->default('new')->index();
                $table->date('pitched_at')->nullable();
                $table->date('signed_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        // Where Venyo's alerts go (failed payouts, paused restaurants). Changed in the admin dashboard.
        if (Schema::hasTable('settings') && !DB::table('settings')->where('key', 'alert_email')->exists()) {
            DB::table('settings')->insert(['key' => 'alert_email', 'value' => 'engahmedhisham2@gmail.com', 'created_at' => now(), 'updated_at' => now()]);
        }

        // Starting credit packages at the plain price of 10 EGP a credit. Venyo edits them in the admin dashboard.
        if (DB::table('credit_packages')->count() === 0) {
            $now = now();
            DB::table('credit_packages')->insert([
                ['name' => '100 credits', 'credits' => 100, 'price' => 1000, 'is_active' => 1, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['name' => '500 credits', 'credits' => 500, 'price' => 5000, 'is_active' => 1, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
                ['name' => '1,000 credits', 'credits' => 1000, 'price' => 10000, 'is_active' => 1, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }

    public function down(): void
    {
        // (settings rows are kept)
        foreach (['leads', 'campaign_recipients', 'campaigns', 'credit_ledger', 'credit_packages'] as $table) {
            Schema::dropIfExists($table);
        }

        $drop = [
            'restaurants'          => ['average_spend', 'credit_balance', 'free_credits_granted_at', 'campaigns_paused_at', 'campaigns_paused_reason'],
            'restaurant_guests'    => ['email_status'],
            'time_slots'           => ['capacity'],
            'time_slot_exceptions' => ['access'],
            'invoices'             => ['credits'],
            'subscriptions'        => ['reminder_3d_after_sent_at', 'reminder_7d_after_sent_at'],
            'reservations'         => ['campaign_id', 'campaign_recipient_id'],
        ];
        foreach ($drop as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn(Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
    }
};
