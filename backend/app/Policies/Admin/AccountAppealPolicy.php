<?php

namespace App\Policies\Admin;

use App\Models\Admin\Admin;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\ModerationAction;
use App\Services\Admin\AdminAuthorizationService;

class AccountAppealPolicy
{
    public function eligible(Admin $actor): bool
    {
        return $actor->isActive() && ! $actor->recovery_required && $actor->hasTwoFactorEnabled()
            && app(AdminAuthorizationService::class)->hasAllPermissions($actor, ['appeals.view', 'appeals.review', 'moderation.actions.view']);
    }

    public function review(Admin $actor, AccountAppeal $appeal): bool
    {
        return $this->eligible($actor) && $appeal->status === 'under_review' && $appeal->resolved_at === null
            && (int) $appeal->assigned_to_admin_id === $actor->id && ($appeal->escalated_at === null || $actor->isSuperAdmin());
    }

    public function resolve(Admin $actor, AccountAppeal $appeal, ModerationAction $action, bool $approve): bool
    {
        if (! $this->eligible($actor) || $action->target_type !== 'user'
            || (int) $appeal->moderation_action_id !== $action->id || (int) $appeal->user_id !== (int) $action->target_id
            || ! in_array($action->action_type, ['suspend_account', 'ban_account'], true)) {
            return false;
        }
        $permanent = $action->action_type === 'ban_account';
        $issuer = $action->issuer_role ?? $action->admin?->role;
        if (($permanent && ! $actor->isSuperAdmin()) || (! $actor->isSuperAdmin() && $issuer !== 'admin')) {
            return false;
        }
        $suffix = $permanent ? 'permanent' : 'temporary';
        $permissions = ['appeals.resolve_'.$suffix];
        if ($approve) {
            $permissions = [...$permissions, 'moderation.actions.reverse_'.$suffix, 'users.restore_'.$suffix];
        }

        return app(AdminAuthorizationService::class)->hasAllPermissions($actor, $permissions);
    }
}
