<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class AdminAccountSecurity
{
    // The caller must hold the administrator row lock inside its security transaction.
    public function invalidateLocked(Admin $admin): void
    {
        $admin->auth_version++;
        $admin->save();
        if ($admin->isAdmin() && Schema::hasTable('admin_invitations')) {
            DB::table('admin_invitations')->where('admin_id', $admin->id)->whereNull('consumed_at')
                ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        }
        DB::table('admin_sessions')->where('user_id', $admin->id)->whereNull('revoked_at')
            ->update(AdminSessionService::revokedValues());
    }

    public function invalidate(Request $request, Admin $target, bool $deactivate = false): void
    {
        DB::transaction(function () use ($request, $target, $deactivate) {
            $sessions = app(AdminSessionService::class);
            $actor = $sessions->lockCurrentActor($request);
            Gate::forUser($actor)->authorize($deactivate ? 'admins.deactivate' : 'admins.security.reset');
            $locked = Admin::query()->lockForUpdate()->findOrFail($target->id);
            if ($deactivate) {
                abort_if($locked->isSuperAdmin(), 403);
                $locked->is_active = false;
            }
            $sessions->consumeReauthentication($request);
            $this->invalidateLocked($locked);
            AdminSecurityEvents::mutation($request, $actor, 'admin_security_invalidated',
                'admin.security_invalidated', $locked, ['deactivated' => $deactivate]);
        });
    }
}
