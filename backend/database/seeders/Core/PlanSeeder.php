<?php

namespace Database\Seeders\Core;

use App\Models\Commerce\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            [
                'name' => 'Free',
                'slug' => 'free',
                'price' => '0.000',
                'currency' => 'JOD',
                'billing_period' => 'none',
                'is_active' => true,
                'feature_limits' => ['advanced_analytics' => false, 'progress_pdf_reports' => false, 'advanced_customization' => false, 'ai_progress_analysis' => ['limit' => 3, 'period' => 'month'], 'ai_writing' => ['limit' => 10, 'period' => 'month'], 'ai_recaps' => ['limit' => 2, 'period' => 'month']],
            ],
            [
                'name' => 'Premium',
                'slug' => 'premium-monthly',
                'price' => '4.990',
                'currency' => 'JOD',
                'billing_period' => 'monthly',
                'is_active' => true,
                'feature_limits' => ['advanced_analytics' => true, 'progress_pdf_reports' => true, 'advanced_customization' => true, 'ai_progress_analysis' => ['limit' => 30, 'period' => 'month'], 'ai_writing' => ['limit' => 100, 'period' => 'month'], 'ai_recaps' => ['limit' => 10, 'period' => 'month']],
            ],
        ] as $plan) {
            Plan::unguarded(fn () => Plan::firstOrCreate(['slug' => $plan['slug']], $plan));
        }
    }
}
