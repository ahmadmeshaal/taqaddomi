<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class GoogleCompleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->user('web');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['username' => is_string($this->username) ? strtolower(trim($this->username)) : $this->username]);
    }

    public function rules(): array
    {
        return RegisterRequest::profileRules();
    }
}
