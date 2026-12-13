<?php

namespace App\Http\Requests\Admin\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserModerationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        $operation = $this->route('operation');
        $reversal = in_array($operation, ['restore', 'unban'], true);
        $rules = [
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9._:-]{8,100}\z/'],
            'duration_days' => $operation === 'suspend' ? ['required', 'integer', Rule::in([1, 3, 7, 14, 30])] : ['prohibited'],
            'report_id' => $reversal ? ['prohibited'] : ['nullable', 'integer', 'min:1'],
            'moderation_action_id' => $reversal ? ['required', 'integer', 'min:1'] : ['prohibited'],
        ];
        foreach (['admin_id', 'user_id', 'account_status', 'action_type', 'status', 'starts_at', 'ends_at',
            'revoked_by', 'revoked_at', 'auth_version', 'role'] as $controlled) {
            $rules[$controlled] = ['prohibited'];
        }

        return $rules;
    }
}
