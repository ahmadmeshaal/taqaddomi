<?php

namespace App\Policies\Admin;

use App\Models\Admin\Admin;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Services\Admin\AdminAuthorizationService;
use App\Services\Admin\ModerationContentAccess;
use Illuminate\Http\Request;

class SocialModerationPolicy
{
    public function view(Admin $actor, Post|Comment $resource): bool
    {
        return app(AdminAuthorizationService::class)->hasPermission($actor,
            ($resource instanceof Post ? 'posts' : 'comments').'.view_moderation');
    }

    public function moderate(Admin $actor, Post|Comment $resource, Request $request): bool
    {
        return app(AdminAuthorizationService::class)->hasPermission($actor,
            ($resource instanceof Post ? 'posts' : 'comments').'.moderate')
            && (app(ModerationContentAccess::class)->publicVisibility($resource)
                || app(ModerationContentAccess::class)->report($request, $resource, true) !== null);
    }
}
