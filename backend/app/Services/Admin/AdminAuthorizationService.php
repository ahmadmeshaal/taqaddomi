<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;

class AdminAuthorizationService
{
    public static function supportsRole(?string $role): bool
    {
        return in_array($role, ['admin', 'super_admin'], true);
    }

    public function permissionsFor(Admin $admin): array
    {
        if (! $admin->isActive() || ! self::supportsRole($admin->role)) {
            return [];
        }

        $catalog = config('admin_permissions');

        return array_keys($admin->isSuperAdmin() ? $catalog : array_filter($catalog));
    }

    public function hasPermission(Admin $admin, string $permission): bool
    {
        return in_array($permission, $this->permissionsFor($admin), true);
    }

    public function hasAnyPermission(Admin $admin, array $permissions): bool
    {
        return array_intersect($permissions, $this->permissionsFor($admin)) !== [];
    }

    public function hasAllPermissions(Admin $admin, array $permissions): bool
    {
        return $permissions !== [] && array_diff($permissions, $this->permissionsFor($admin)) === [];
    }
}
