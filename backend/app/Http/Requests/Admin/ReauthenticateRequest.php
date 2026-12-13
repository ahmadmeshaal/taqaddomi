<?php

namespace App\Http\Requests\Admin;

class ReauthenticateRequest extends VerifyTwoFactorRequest
{
    public function rules(): array
    {
        return parent::rules() + ['password' => ['required', 'string', 'max:72'], 'admin_id' => ['prohibited']];
    }
}
