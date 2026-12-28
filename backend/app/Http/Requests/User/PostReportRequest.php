<?php

namespace App\Http\Requests\User;

use App\Models\Moderation\Report;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PostReportRequest extends FormRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', Rule::in(Report::REASONS)], 'description' => ['nullable', 'string', 'max:2000'],
            'reporter_id' => ['prohibited'], 'reportable_id' => ['prohibited'], 'reportable_type' => ['prohibited'],
            'priority' => ['prohibited'], 'status' => ['prohibited'], 'evidence' => ['prohibited']];
    }
}
