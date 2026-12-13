<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Security\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AdminSecurityEvents
{
    public static function denied(string $event, Request $request, array $details = []): void
    {
        $actor = $request->user('admin');
        if (! $actor instanceof Admin) {
            return;
        }

        $route = $request->route()?->getName();
        if (Cache::add('admin-security-denied:'.$event.':'.$actor->id.':'.$route, true, 60)) {
            AuthenticationEvents::record($event, $request, $actor, metadata: $details + ['route' => $route]);
        }
    }

    public static function mutation(Request $request, Admin $actor, string $event, string $action, Admin $target, array $details): void
    {
        AuthenticationEvents::record($event, $request, $actor, metadata: $details);
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'action' => $action,
            'target_type' => 'admin',
            'target_id' => $target->id,
            'after_data' => $details,
            'occurred_at' => now(),
        ]);
        if ($actor->id !== $target->id) {
            SecurityEvent::create([
                'admin_id' => $target->id,
                'event_type' => $event,
                'metadata' => ['actor_admin_id' => $actor->id],
                'occurred_at' => now(),
            ]);
        }
    }
}
