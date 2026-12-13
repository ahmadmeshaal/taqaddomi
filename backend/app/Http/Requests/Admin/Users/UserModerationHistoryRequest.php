<?php

namespace App\Http\Requests\Admin\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserModerationHistoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'action_type' => ['sometimes', Rule::in(['warning', 'suspend_account', 'ban_account', 'restrict_posting', 'restrict_messaging'])],
            'status' => ['sometimes', Rule::in(['active', 'expired', 'revoked'])],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
