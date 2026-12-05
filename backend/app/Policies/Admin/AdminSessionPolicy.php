<?php

namespace App\Policies\Admin;

use App\Models\Admin\Admin;

class AdminSessionPolicy
{
    public function revoke(Admin $actor, object $session): bool
    {
        return (int) $session->user_id === $actor->id;
    }
}
