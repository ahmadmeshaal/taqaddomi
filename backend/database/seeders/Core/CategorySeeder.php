<?php

namespace Database\Seeders\Core;

use App\Models\Tracking\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Programming', 'البرمجة', 'programming', 'code'],
            ['Education', 'التعليم', 'education', 'graduation-cap'],
            ['Fitness', 'اللياقة البدنية', 'fitness', 'dumbbell'],
            ['Reading', 'القراءة', 'reading', 'book-open'],
            ['Personal Development', 'التطوير الشخصي', 'personal-development', 'trending-up'],
            ['Languages', 'اللغات', 'languages', 'languages'],
            ['Career', 'المسار المهني', 'career', 'briefcase'],
            ['Business', 'الأعمال', 'business', 'building-2'],
            ['Art & Creativity', 'الفن والإبداع', 'art-creativity', 'palette'],
            ['Health & Wellness', 'الصحة والعافية', 'health-wellness', 'heart-pulse'],
            ['Productivity', 'الإنتاجية', 'productivity', 'timer'],
            ['Habits', 'العادات', 'habits', 'calendar-check'],
        ] as [$name, $arabic, $slug, $icon]) {
            Category::firstOrCreate(['slug' => $slug], ['name_en' => $name, 'name_ar' => $arabic, 'icon' => $icon]);
        }
    }
}
