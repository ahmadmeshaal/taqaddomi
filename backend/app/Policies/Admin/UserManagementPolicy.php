<?php

namespace App\Policies\Admin;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Moderation\ModerationAction;
use App\Services\Admin\AdminAuthorizationService;

class UserManagementPolicy
{
    public function __construct(private AdminAuthorizationService $permissions) {}

    public function viewAny(mixed $actor): bool
    {
        return $this->allows($actor, 'users.view');
    }

    public function view(mixed $actor, User $user): bool
    {
        return $this->viewAny($actor);
    }

    public function viewActivitySummary(mixed $actor, User $user): bool
    {
        return $this->view($actor, $user);
    }

    public function viewModerationHistory(mixed $actor, User $user): bool
    {
        return $this->view($actor, $user) && $this->allows($actor, 'moderation.actions.view');
    }

    public function moderate(mixed $actor, User $user, string $operation, ?ModerationAction $action = null): bool
    {
        $permission = match ($operation) {
            'warn' => 'users.warn', 'suspend' => 'users.suspend', 'ban' => 'users.ban',
            'restore' => 'users.restore_temporary', 'unban' => 'users.restore_permanent', default => '',
        };

        if (! $this->allows($actor, $permission)) {
            return false;
        }
        if (in_array($operation, ['ban', 'unban'], true) && ! $actor->isSuperAdmin()) {
            return false;
        }

        return $action === null || ($action->target_type === $user->getMorphClass() && $action->target_id == $user->id
            && ($actor->isSuperAdmin() || ($action->issuer_role ?? $action->admin?->role) === 'admin'));
    }

    private function allows(mixed $actor, string $permission): bool
    {
        return $actor instanceof Admin && $this->permissions->hasPermission($actor, $permission);
    }
}
