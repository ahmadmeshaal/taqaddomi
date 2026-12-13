<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class JourneyEntryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:150'],
            'content' => ['nullable', 'string', 'max:20000'],
            'activity_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'duration_minutes' => ['nullable', 'integer', 'between:1,1440'],
            'visibility' => ['sometimes', 'required', 'in:private,public'],
            'link' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'files' => ['sometimes', 'array', 'list', 'max:4'],
            'files.*' => ['required', 'file', 'max:51200'],
            'remove_attachments' => ['sometimes', 'array', 'list', 'max:20'],
            'remove_attachments.*' => ['integer', 'min:1', 'distinct'],
            'media_asset_id' => ['prohibited'],
            'media_asset_ids' => ['prohibited'],
            'uploaded_by' => ['prohibited'],
        ];
    }
}
