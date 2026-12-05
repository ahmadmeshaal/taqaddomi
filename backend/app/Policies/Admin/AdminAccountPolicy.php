<?php

namespace App\Policies\Admin;

use App\Models\Admin\Admin;
use App\Services\Admin\AdminAuthorizationService;

class AdminAccountPolicy
{
    public function viewAny(Admin $actor): bool
    {
        return $this->allowed($actor, 'admins.view');
    }

    public function view(Admin $actor, Admin $target): bool
    {
        return $this->viewAny($actor);
    }

    public function create(Admin $actor): bool
    {
        return $this->allowed($actor, 'admins.create');
    }

    public function update(Admin $actor, Admin $target): bool
    {
        return $this->mutable($actor, $target, 'admins.update');
    }

    public function deactivate(Admin $actor, Admin $target): bool
    {
        return $this->mutable($actor, $target, 'admins.deactivate') && $target->isActive();
    }

    public function reactivate(Admin $actor, Admin $target): bool
    {
        return $this->mutable($actor, $target, 'admins.reactivate') && ! $target->isActive();
    }

    public function resendInvitation(Admin $actor, Admin $target): bool
    {
        return $this->mutable($actor, $target, 'admins.create') && $target->isActive()
            && ($target->recovery_required || ! $target->hasTwoFactorEnabled());
    }

    public function resetSecurity(Admin $actor, Admin $target): bool
    {
        return $this->mutable($actor, $target, 'admins.security.reset') && $target->isActive();
    }

    public function viewSessions(Admin $actor, Admin $target): bool
    {
        return $this->mutable($actor, $target, 'admins.sessions.view');
    }

    public function revokeSession(Admin $actor, Admin $target): bool
    {
        return $this->mutable($actor, $target, 'admins.sessions.revoke');
    }

    public function viewActivityHistory(Admin $actor, Admin $target): bool
    {
        return $this->view($actor, $target)
            && $this->allowed($actor, 'audit_logs.view') && $this->allowed($actor, 'security_events.view');
    }

    private function mutable(Admin $actor, Admin $target, string $permission): bool
    {
        return $target->isAdmin() && $this->allowed($actor, $permission);
    }

    private function allowed(Admin $actor, string $permission): bool
    {
        return $actor->isSuperAdmin() && app(AdminAuthorizationService::class)->hasPermission($actor, $permission);
    }
}
