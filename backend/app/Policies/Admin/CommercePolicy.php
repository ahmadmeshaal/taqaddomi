<?php

namespace App\Policies\Admin;

use App\Models\Admin\Admin;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Subscription;
use App\Services\Admin\AdminAuthorizationService;

class CommercePolicy
{
    private function permits(Admin $actor, string $permission): bool
    {
        return $actor->isActive() && ! $actor->recovery_required && $actor->hasTwoFactorEnabled()
            && app(AdminAuthorizationService::class)->hasPermission($actor, $permission);
    }

    public function manage(Admin $actor, Plan|Subscription $target): bool
    {
        return $this->permits($actor, $target instanceof Plan ? 'plans.manage' : 'subscriptions.manage');
    }

    public function createPlan(Admin $actor): bool
    {
        return $this->permits($actor, 'plans.manage');
    }

    public function createSubscription(Admin $actor): bool
    {
        return $this->permits($actor, 'subscriptions.manage');
    }
}
