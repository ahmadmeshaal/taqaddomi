<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class PostCommentRequest extends FormRequest
{
    public function rules(): array
    {
        return ['content' => ['required', 'string', 'max:4000'], 'post_id' => ['prohibited'],
            'user_id' => ['prohibited'], 'parent_id' => ['prohibited']];
    }
}
