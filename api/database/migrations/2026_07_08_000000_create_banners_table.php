<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('tag')->nullable();          // small eyebrow text e.g. "Premium restaurants"
            $table->string('title');                     // main headline
            $table->string('subtitle')->nullable();      // secondary line
            $table->string('image_path');                // background image (public disk)
            $table->string('button_text')->nullable();   // CTA label
            $table->string('button_link')->nullable();   // CTA url
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
    }
};
