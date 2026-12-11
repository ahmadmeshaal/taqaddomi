<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['identity' => ['required', 'string', 'max:254'], 'password' => ['required', 'string', 'max:128'], 'remember' => ['sometimes', 'boolean']];
    }
}
