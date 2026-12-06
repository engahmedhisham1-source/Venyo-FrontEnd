<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Facility;

class FacilitySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $facilities = [
            ['name_en' => 'Wi-Fi', 'name_ar' => 'إنترنت لاسلكي', 'icon' => 'fas fa-wifi'],
            ['name_en' => 'Outdoor Seating', 'name_ar' => 'جلسات خارجية', 'icon' => 'fas fa-umbrella'],
            ['name_en' => 'Valet Parking', 'name_ar' => 'خدمة صف السيارات', 'icon' => 'fas fa-car'],
            ['name_en' => 'Credit Cards', 'name_ar' => 'البطاقات الائتمانية', 'icon' => 'far fa-credit-card'],
            ['name_en' => 'Family Friendly', 'name_ar' => 'مناسب للعائلات', 'icon' => 'fas fa-users'],
            ['name_en' => 'Live Music', 'name_ar' => 'موسيقى حية', 'icon' => 'fas fa-music'],
            ['name_en' => 'Shisha', 'name_ar' => 'شيشة', 'icon' => 'fas fa-smoking'],
            ['name_en' => 'VIP Areas', 'name_ar' => 'مناطق كبار الشخصيات', 'icon' => 'fas fa-gem'],
            ['name_en' => 'Handicap Accessible', 'name_ar' => 'مدخل لذوي الاحتياجات الخاصة', 'icon' => 'fas fa-wheelchair'],
            ['name_en' => 'Pet Friendly', 'name_ar' => 'صديق للأليفة', 'icon' => 'fas fa-paw'],
        ];

        foreach ($facilities as $facility) {
            Facility::updateOrCreate(['name_en' => $facility['name_en']], $facility);
        }
    }
}
