<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JourneyRequest extends FormRequest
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
            'type' => ['prohibited'],
            'user_id' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
