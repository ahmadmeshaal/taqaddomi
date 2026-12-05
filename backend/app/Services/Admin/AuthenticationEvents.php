<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;
use App\Models\Security\SecurityEvent;
use Illuminate\Http\Request;

class AuthenticationEvents
{
    public static function record(string $type, Request $request, ?Admin $admin, ?string $method = null, ?array $metadata = null): void
    {
        $meta = $method ? ['method' => $method] : [];

        if ($metadata) {
            $meta = array_merge($meta, $metadata);
        }

        SecurityEvent::create([
            'admin_id' => $admin?->id,
            'event_type' => $type,
            'ip_address' => $request->ip(),
            'metadata' => $meta ?: null,
            'occurred_at' => now(),
        ]);
    }
}
