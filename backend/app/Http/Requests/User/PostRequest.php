<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class PostRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'content' => ['nullable', 'string', 'max:20000'],
            'visibility' => ['required', 'in:private,followers,public'],
            'version' => $this->isMethod('PATCH') ? ['required', 'string', 'size:64'] : ['prohibited'],
            'link' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'files' => ['sometimes', 'array', 'list', 'max:4'],
            'files.*' => ['required', 'file', 'max:51200'],
            'remove_attachments' => ['sometimes', 'array', 'list', 'max:20'],
            'remove_attachments.*' => ['integer', 'min:1', 'distinct'],
            'request_id' => $this->isMethod('POST') ? ['required', 'uuid'] : ['prohibited'],
            'entry_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'media_asset_id' => ['prohibited'],
            'media_asset_ids' => ['prohibited'],
        ];
    }
}
