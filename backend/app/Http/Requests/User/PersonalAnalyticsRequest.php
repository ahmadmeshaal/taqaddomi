<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PersonalAnalyticsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web') !== null;
    }

    public function rules(): array
    {
        return [
            'range' => ['sometimes', Rule::in(['7', '30', '90', 'custom', 'day', 'week', 'month', 'year'])],
            'from' => ['required_if:range,custom', 'prohibited_unless:range,custom', 'date_format:Y-m-d'],
            'to' => ['required_if:range,custom', 'prohibited_unless:range,custom', 'date_format:Y-m-d', 'after_or_equal:from'],
            'on' => ['sometimes', 'prohibited_unless:range,day,week,month,year', 'date_format:Y-m-d'],
            'tracker_id' => ['sometimes', 'integer', 'min:1'],
            'type' => ['sometimes', Rule::in(['journey', 'habit'])],
            'interval' => ['sometimes', Rule::in(['day', 'week', 'month', 'year'])],
            'tracker_page' => ['sometimes', 'integer', 'between:1,100000'],
        ];
    }
}
