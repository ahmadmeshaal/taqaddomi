<?php

namespace App\Http\Requests\Admin\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserListRequest extends FormRequest
{
    public const STATUSES = ['active', 'suspended', 'banned', 'deactivated', 'pending_deletion'];

    protected function prepareForValidation(): void
    {
        foreach (['email_verified', 'is_creator'] as $field) {
            if (in_array($this->input($field), ['true', 'false'], true)) {
                $this->merge([$field => $this->input($field) === 'true']);
            }
        }
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'email_verified' => ['sometimes', 'boolean'],
            'account_visibility' => ['sometimes', Rule::in(['private', 'public'])],
            'age_group' => ['sometimes', Rule::in(['minor', 'adult', 'unknown'])],
            'is_creator' => ['sometimes', 'boolean'],
            'plan' => ['sometimes', Rule::in(['free', 'premium'])],
            'registered_from' => ['sometimes', 'date_format:Y-m-d'],
            'registered_to' => ['sometimes', 'date_format:Y-m-d', Rule::when($this->filled('registered_from'), 'after_or_equal:registered_from')],
            'sort_by' => ['sometimes', Rule::in(['id', 'username', 'full_name', 'created_at', 'account_status'])],
            'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
