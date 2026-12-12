<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web') !== null;
    }

    public function rules(): array
    {
        return [
            'full_name' => ['sometimes', 'required', 'string', 'min:2', 'max:80'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:300'],
            'occupation' => ['sometimes', 'nullable', 'string', 'max:80'],
            'country' => ['sometimes', 'nullable', 'string', 'max:80'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'external_links' => ['sometimes', 'array', 'max:5'],
            'external_links.*' => ['required', 'url:http,https', 'max:2048'],
            'account_visibility' => ['sometimes', Rule::in(['private', 'public'])],
            'profile_preferences' => ['sometimes', 'array:show_bio,show_occupation,show_country,show_city,show_links,show_interests'],
            'profile_preferences.*' => ['boolean'],
        ];
    }
}
