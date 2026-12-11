<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release C5, the ledger (B38, H1): Boss's note on each ledger line.
 * Only adds a column; safe to run twice.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'admin_note')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('admin_note', 500)->nullable();
            });
        }
    }

    public function down(): void
    {
        // Notes are records; a rollback never deletes them.
    }
};
