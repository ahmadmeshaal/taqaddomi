<?php

namespace Database\Seeders\Core;

use App\Models\Admin\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'platform.name' => 'Taqaddomi',
            'registration.enabled' => true,
            'features.ai.enabled' => true,
            'features.marketplace.enabled' => true,
            'features.creators.enabled' => true,
            'features.messaging.enabled' => true,
            'commerce.demo_enabled' => true,
            'ai.provider' => 'gemini',
            'ai.requests_enabled' => false,
            'moderation.reports_enabled' => true,
            'moderation.appeals_enabled' => true,
            'dashboard.timezone' => 'Asia/Amman',
            'dashboard.week_start' => 'sunday',
            'maintenance.user_app_enabled' => false,
            'media.max_image_size_mb' => 10,
            'media.max_video_size_mb' => 50,
        ] as $key => $value) {
            SystemSetting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
