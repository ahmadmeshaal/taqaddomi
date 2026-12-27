<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SocialActionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['operation' => $this->route('operation')]);
    }

    public function rules(): array
    {
        return ['operation' => ['required', Rule::in([
            'follow', 'unfollow', 'accept', 'reject', 'cancel', 'remove', 'block', 'unblock',
        ])]];
    }
}
