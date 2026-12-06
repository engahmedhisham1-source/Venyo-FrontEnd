<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('restaurant_id')->nullable()->constrained()->nullOnDelete();

            $table->decimal('amount', 10, 2);              // restaurant share disbursed (60% of total)
            $table->string('issuer')->nullable();
            $table->string('environment')->default('staging'); // staging | production

            $table->enum('status', ['pending', 'processing', 'success', 'failed', 'skipped'])
                ->default('pending');

            $table->string('client_reference_id')->nullable()->index();
            $table->string('transaction_id')->nullable()->index();
            $table->string('status_code')->nullable();
            $table->text('status_description')->nullable();
            $table->json('response')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('disbursed_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payouts');
    }
};
