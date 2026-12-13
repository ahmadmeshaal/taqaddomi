<?php

namespace App\Http\Requests\Admin\Dashboard;

use App\Services\Admin\Dashboard\AnalyticsPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardAnalyticsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'period' => ['sometimes', Rule::in(AnalyticsPeriod::TYPES)],
            'from' => ['required_if:period,custom', 'prohibited_unless:period,custom', 'date_format:Y-m-d'],
            'to' => ['required_if:period,custom', 'prohibited_unless:period,custom', 'date_format:Y-m-d', 'after_or_equal:from'],
            'granularity' => ['sometimes', Rule::in(['day', 'week', 'month'])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
