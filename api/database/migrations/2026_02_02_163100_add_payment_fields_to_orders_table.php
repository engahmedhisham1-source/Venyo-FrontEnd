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
        Schema::table('orders', function (Blueprint $table) {
            $table->enum('payment_status', ['pending', 'paid', 'failed'])->default('pending')->after('total');
            $table->decimal('online_amount', 10, 2)->nullable()->after('payment_status')->comment('70% of total');
            $table->decimal('remaining_amount', 10, 2)->nullable()->after('online_amount')->comment('30% - pay at restaurant');
            $table->decimal('venyo_commission', 10, 2)->nullable()->after('remaining_amount')->comment('10% of total');
            $table->decimal('restaurant_share', 10, 2)->nullable()->after('venyo_commission')->comment('60% of total');
            $table->timestamp('paid_at')->nullable()->after('restaurant_share');
            $table->foreignId('payment_transaction_id')->nullable()->after('paid_at')->constrained('payment_transactions')->nullOnDelete();
            $table->boolean('refund_policy_accepted')->default(false)->after('payment_transaction_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['payment_transaction_id']);
            $table->dropColumn([
                'payment_status',
                'online_amount',
                'remaining_amount',
                'venyo_commission',
                'restaurant_share',
                'paid_at',
                'payment_transaction_id',
                'refund_policy_accepted'
            ]);
        });
    }
};
