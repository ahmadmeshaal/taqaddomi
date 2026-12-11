<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => is_string($this->email) ? strtolower(trim($this->email)) : $this->email,
            'username' => is_string($this->username) ? strtolower(trim($this->username)) : $this->username]);
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:24', 'regex:/^[a-z0-9._]+$/D', 'unique:users,username',
                Rule::unique('username_registry', 'username')->where(fn ($query) => $query->where(fn ($q) => $q->whereNull('reserved_until')->orWhere('reserved_until', '>', now())))],
            'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->subYears(13)->toDateString()],
            'password' => ['bail', 'required', 'string', 'max:128', 'confirmed', 'regex:/[\p{S}\p{P}]/u', Password::min(8)->mixedCase()->numbers()->symbols()],
        ];
    }
}
