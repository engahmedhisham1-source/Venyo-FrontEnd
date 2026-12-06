<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question');
            $table->text('answer');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Seed the official FAQ content so the public page keeps working immediately.
        $now = now();
        $faqs = [
            ['What is venyo?', 'Venyo is a technological platform that empowers restaurants with intelligent management tools while giving guests the freedom to discover, reserve, and pre-order with absolute confidence.'],
            ['Do I need an account to book?', 'Yes, you need to sign up to be able to enjoy using all the features.'],
            ['Is there any booking fee?', 'No, there is no booking fee. However, there is a deposit to be paid when you pre-order food.'],
            ['Which countries and cities are supported?', 'Coverage is expanding. You can filter by country and city on the homepage to see currently available locations.'],
            ['How does pre-order work?', 'Simple. You browse the restaurant menu, and select the dishes that you want the restaurant to prepare for you upon arrival. And then you pay a deposit and all set.'],
            ['Can I modify or cancel a booking?', 'Yes, you can. Go to your profile in the top right corner in the homepage. Tap on "Dining history". And modify or cancel a booking.'],
            ['Where do time slots come from?', 'Time slots are generated automatically by the system. The system only shows the available time slots.'],
            ['Do you support large group bookings?', 'Yes, we do. You can choose up to 20 people in one booking.'],
            ['Are menu links accurate?', 'Yes, menu link and menu list are accurate, as the restaurant itself is the one who provides it.'],
            ['How can I contact support?', 'You can either call our hotline number (01201165556), or email us at support@venyo.site.'],
        ];

        $rows = [];
        foreach ($faqs as $i => $faq) {
            $rows[] = [
                'question'   => $faq[0],
                'answer'     => $faq[1],
                'sort_order' => $i + 1,
                'is_active'  => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('faqs')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
    }
};
