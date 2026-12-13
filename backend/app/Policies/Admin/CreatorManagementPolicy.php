<?php

namespace App\Policies\Admin;

use App\Models\Admin\Admin;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use App\Services\Admin\AdminAuthorizationService;

class CreatorManagementPolicy
{
    public function reviewer(Admin $actor): bool
    {
        return $actor->isActive() && ! $actor->recovery_required && $actor->hasTwoFactorEnabled()
            && app(AdminAuthorizationService::class)->hasAllPermissions($actor, ['creators.view', 'creators.applications.review']);
    }

    public function inspect(Admin $actor, CreatorApplication $application): bool
    {
        return $this->reviewer($actor) && $application->status === 'pending' && (int) $application->assigned_to_admin_id === $actor->id;
    }

    public function resolve(Admin $actor, CreatorApplication $application): bool
    {
        return $this->reviewer($actor) && (int) $application->assigned_to_admin_id === $actor->id
            && app(AdminAuthorizationService::class)->hasPermission($actor, 'creators.applications.resolve');
    }

    public function manage(Admin $actor, CreatorProfile $creator, string $operation): bool
    {
        return $this->reviewer($actor) && ($operation !== 'revoke' || $actor->isSuperAdmin())
            && app(AdminAuthorizationService::class)->hasPermission($actor, 'creators.manage');
    }
}
