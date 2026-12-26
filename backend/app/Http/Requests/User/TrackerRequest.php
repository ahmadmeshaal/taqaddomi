<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TrackerRequest extends FormRequest
{
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'title' => [$creating ? 'required' : 'sometimes', 'required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'tag_ids' => ['sometimes', 'array', 'list', 'max:20'],
            'tag_ids.*' => ['integer', 'distinct', Rule::exists('tags', 'id')->where('is_active', true)],
            'visibility' => ['sometimes', Rule::in(['private', 'public'])],
            'start_date' => [$creating ? 'sometimes' : 'prohibited', 'date_format:Y-m-d'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'timezone' => ['prohibited'],
            'type' => $creating ? ['sometimes', 'required', Rule::in(['journey', 'habit'])] : ['prohibited'],
            'schedule' => ['sometimes', 'required', 'array:rule_type,weekdays,frequency_period,target_count'],
            'schedule.rule_type' => ['required_with:schedule', Rule::in(['daily', 'weekdays', 'frequency'])],
            'schedule.weekdays' => ['missing_unless:schedule.rule_type,weekdays', 'required_if:schedule.rule_type,weekdays', 'array', 'list', 'between:1,7'],
            'schedule.weekdays.*' => ['integer', 'between:0,6', 'distinct'],
            'schedule.frequency_period' => ['missing_unless:schedule.rule_type,frequency', 'required_if:schedule.rule_type,frequency', Rule::in(['week', 'month'])],
            'schedule.target_count' => ['missing_unless:schedule.rule_type,frequency', 'required_if:schedule.rule_type,frequency', 'integer', 'between:1,65535'],
            'user_id' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
