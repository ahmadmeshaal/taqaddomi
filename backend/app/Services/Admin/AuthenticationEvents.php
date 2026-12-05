<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;
use App\Models\Security\SecurityEvent;
use Illuminate\Http\Request;

class AuthenticationEvents
{
    public static function record(string $type, Request $request, ?Admin $admin, ?string $method = null): void
    {
        SecurityEvent::create([
            'admin_id' => $admin?->id,
            'event_type' => $type,
            'ip_address' => $request->ip(),
            'metadata' => $method ? ['method' => $method] : null,
            'occurred_at' => now(),
        ]);
    }
}
