<?php

namespace App\Policies\Admin;

use App\Models\Admin\Admin;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Admin\AdminAuthorizationService;
use App\Services\Admin\ModerationContentAccess;
use Illuminate\Http\Request;

class TrackingModerationPolicy
{
    public function view(Admin $actor, Tracker|Entry $resource): bool
    {
        return app(AdminAuthorizationService::class)->hasPermission($actor,
            $resource instanceof Entry ? 'entries.view_moderation' : 'trackers.view_moderation');
    }

    public function moderate(Admin $actor, Tracker|Entry $resource, Request $request): bool
    {
        return app(AdminAuthorizationService::class)->hasPermission($actor,
            $resource instanceof Entry ? 'entries.moderate' : 'trackers.moderate')
            && (app(ModerationContentAccess::class)->publicVisibility($resource)
                || app(ModerationContentAccess::class)->report($request, $resource, true) !== null);
    }
}
