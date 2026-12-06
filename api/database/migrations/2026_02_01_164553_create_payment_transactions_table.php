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
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();

            // Relationships
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();

            // Paymob identifiers
            $table->string('paymob_order_id')->nullable()->index();
            $table->string('paymob_transaction_id')->nullable()->unique();

            // Payment details
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3)->default('EGP');

            // Status tracking
            $table->enum('status', [
                'pending',      // Initial state
                'processing',   // Payment in progress
                'success',      // Payment successful
                'failed',       // Payment failed
                'voided',       // Transaction voided
                'refunded'      // Transaction refunded
            ])->default('pending');

            // Response data
            $table->string('payment_method')->nullable(); // card, wallet, etc.
            $table->string('card_brand')->nullable();     // visa, mastercard
            $table->string('card_last_four', 4)->nullable(); // Last 4 digits
            $table->string('failure_reason')->nullable();

            // Security - HMAC verification
            $table->string('hmac_hash')->nullable();
            $table->boolean('hmac_verified')->default(false);

            // Raw response for debugging (stored as JSON)
            $table->json('paymob_response')->nullable();

            // Request metadata
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();

            $table->timestamps();

            // Indexes for performance
            $table->index(['status', 'created_at']);
            $table->index(['restaurant_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
