<?php

namespace App\Http\Requests\User;

use App\Services\Social\PostInteractions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PostReactionRequest extends FormRequest
{
    public function rules(): array
    {
        return ['type' => ['required', Rule::in(PostInteractions::REACTIONS)], 'comment_id' => ['prohibited']];
    }
}
