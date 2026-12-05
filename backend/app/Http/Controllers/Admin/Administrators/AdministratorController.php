<?php

namespace App\Http\Controllers\Admin\Administrators;

use App\Http\Controllers\Controller;
use App\Models\Admin\Admin;
use App\Models\Admin\AdminInvitation;
use App\Models\Admin\AuditLog;
use App\Services\Admin\AdminAccountSecurity;
use App\Services\Admin\AdminInvitationService;
use App\Services\Admin\AdminSecurityEvents;
use App\Services\Admin\AdminSessionService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdministratorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user('admin'))->authorize('viewAny', Admin::class);
        $data = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'], 'role' => ['sometimes', Rule::in(['admin', 'super_admin'])],
            'is_active' => ['sometimes', 'boolean'],
            'enrollment_status' => ['sometimes', Rule::in(['pending_enrollment', 'active', 'inactive', 'recovery_required'])],
            'registered_from' => ['sometimes', 'date'], 'registered_to' => ['sometimes', 'date'],
            'sort_by' => ['sometimes', Rule::in(['id', 'full_name', 'username', 'email', 'created_at', 'last_login_at'])],
            'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Admin::query()->with('twoFactor');
        if ($search = $data['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', '%'.$search.'%')->orWhere('username', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
                if (ctype_digit($search)) {
                    $q->orWhereKey((int) $search);
                }
            });
        }
        foreach (['role', 'is_active'] as $field) {
            if (array_key_exists($field, $data)) {
                $query->where($field, $data[$field]);
            }
        }
        if (isset($data['registered_from'])) {
            $query->whereDate('created_at', '>=', $data['registered_from']);
        }
        if (isset($data['registered_to'])) {
            $query->whereDate('created_at', '<=', $data['registered_to']);
        }
        if (isset($data['enrollment_status'])) {
            match ($data['enrollment_status']) {
                'inactive' => $query->where('is_active', false),
                'recovery_required' => $query->where('is_active', true)->where('recovery_required', true),
                'pending_enrollment' => $query->where('is_active', true)->where('recovery_required', false)
                    ->whereDoesntHave('twoFactor', fn ($q) => $q->whereNotNull('confirmed_at')),
                'active' => $query->where('is_active', true)->where('recovery_required', false)
                    ->whereHas('twoFactor', fn ($q) => $q->whereNotNull('confirmed_at')),
            };
        }
        $page = $query->orderBy($data['sort_by'] ?? 'created_at', $data['sort_direction'] ?? 'desc')
            ->orderBy('id')->paginate($data['per_page'] ?? 20);

        return $this->ok(['items' => $page->getCollection()->map(fn (Admin $admin) => $this->account($admin))->all(),
            'pagination' => $this->pagination($page)]);
    }

    public function statistics(Request $request): JsonResponse
    {
        Gate::forUser($request->user('admin'))->authorize('viewAny', Admin::class);
        $admins = Admin::query()->with('twoFactor')->get();
        $states = $admins->countBy(fn (Admin $admin) => $this->state($admin));

        return $this->ok([
            'total' => $admins->count(), 'ordinary_admins' => $admins->where('role', 'admin')->count(),
            'super_admins' => $admins->where('role', 'super_admin')->count(),
            'fully_enrolled' => $admins->filter(fn (Admin $admin) => $admin->hasTwoFactorEnabled())->count(),
            'active_ordinary_admins' => $admins->filter(fn (Admin $admin) => $admin->isAdmin() && $this->state($admin) === 'active')->count(),
            'inactive' => $states['inactive'] ?? 0, 'pending_enrollment' => $states['pending_enrollment'] ?? 0,
            'recovery_required' => $states['recovery_required'] ?? 0,
            'expired_invitations' => AdminInvitation::query()->where('expires_at', '<=', now())
                ->whereNull('consumed_at')->whereNull('revoked_at')->count(),
        ]);
    }

    public function show(Request $request, string $admin): JsonResponse
    {
        $target = Admin::query()->with('twoFactor')->findOrFail($admin);
        Gate::forUser($request->user('admin'))->authorize('view', $target);
        $invite = $target->invitations()->latest('id')->first();

        return $this->ok([
            'account' => $this->account($target),
            'enrollment' => [
                'state' => $this->state($target), 'two_factor_enabled' => $target->hasTwoFactorEnabled(),
                'confirmed_at' => $target->twoFactor?->confirmed_at?->toIso8601String(),
                'invitation_status' => $invite ? ($invite->consumed_at ? 'consumed' : ($invite->revoked_at ? 'revoked' : ($invite->expires_at->isPast() ? 'expired' : 'issued'))) : null,
                'invitation_expires_at' => $invite?->expires_at?->toIso8601String(),
            ],
            'security_summary' => ['recovery_required' => $target->recovery_required, 'security_events_count' => $target->securityEvents()->count()],
            'session_summary' => ['active_sessions_count' => DB::table('admin_sessions')->where('user_id', $target->id)->whereNull('revoked_at')
                ->where('auth_version', $target->auth_version)->whereNotNull('session_ref')->whereNotNull('authenticated_at')
                ->where('last_activity', '>=', now()->subMinutes(AdminSessionService::IDLE_MINUTES)->timestamp)
                ->where('expires_at', '>', now()->utc()->toDateTimeString())->count()],
            'activity_summary' => ['audit_events_count' => AuditLog::query()->where('target_type', 'admin')->where('target_id', $target->id)->count()],
        ]);
    }

    public function store(Request $request, AdminSessionService $sessions, AdminInvitationService $invitations): JsonResponse
    {
        Gate::forUser($request->user('admin'))->authorize('create', Admin::class);
        $invitations->assertDeliveryConfigured();
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'max:24', Rule::unique('admins', 'username')],
            'email' => ['required', 'email', 'max:254', Rule::unique('admins', 'email')],
            'role' => ['prohibited'], 'password' => ['prohibited'], 'permissions' => ['prohibited'],
            'auth_version' => ['prohibited'], 'is_active' => ['prohibited'], 'two_factor_enabled' => ['prohibited'],
        ]);
        try {
            [$target, $invite, $token] = DB::transaction(function () use ($request, $sessions, $invitations, $data) {
                $actor = $sessions->lockCurrentActor($request);
                $sessions->consumeReauthentication($request);
                $target = Admin::forceCreate([
                    'full_name' => $data['full_name'], 'username' => $data['username'], 'email' => $data['email'],
                    'password' => Hash::make(bin2hex(random_bytes(48))), 'role' => 'admin', 'is_active' => true,
                    'auth_version' => 1,
                ]);
                [$invite, $token] = $invitations->issueLocked($target, $actor, 'initial_enrollment');
                AdminSecurityEvents::mutation($request, $actor, 'admin_invitation_issued', 'admin.created', $target, ['enrollment_status' => 'pending_enrollment']);

                return [$target, $invite, $token];
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['identity' => 'Administrator username or email is already in use.']);
        }
        $delivery = $invitations->deliver($invite, $token);

        return response()->json(['success' => true, 'message' => 'Administrator created successfully.', 'data' => [
            'id' => $target->id, 'role' => 'admin', 'enrollment_status' => 'pending_enrollment',
            'invitation' => ['status' => 'issued', 'expires_at' => $invite->expires_at->toIso8601String(), 'delivery_status' => $delivery],
        ]], 201);
    }

    public function update(Request $request, string $admin, AdminSessionService $sessions): JsonResponse
    {
        $target = Admin::query()->findOrFail($admin);
        Gate::forUser($request->user('admin'))->authorize('update', $target);
        $data = $request->validate([
            'full_name' => ['sometimes', 'required', 'string', 'max:80'],
            'username' => ['sometimes', 'required', 'string', 'max:24', Rule::unique('admins', 'username')->ignore($target->id)],
            'email' => ['prohibited'], 'role' => ['prohibited'], 'password' => ['prohibited'],
            'permissions' => ['prohibited'], 'auth_version' => ['prohibited'], 'is_active' => ['prohibited'],
            'confirmed_at' => ['prohibited'], 'encrypted_secret' => ['prohibited'],
            'recovery_code_hashes' => ['prohibited'], 'last_used_time_step' => ['prohibited'],
        ]);
        abort_if($data === [], 422);
        DB::transaction(function () use ($request, $sessions, $target, $data) {
            $actor = $sessions->lockCurrentActor($request);
            $locked = Admin::query()->lockForUpdate()->findOrFail($target->id);
            abort_unless($locked->isAdmin(), 403);
            $sessions->consumeReauthentication($request);
            $locked->fill($data)->save();
            AdminSecurityEvents::mutation($request, $actor, 'admin_profile_updated', 'admin.updated', $locked, ['changed_fields' => array_keys($data)]);
        });

        return $this->ok($this->account($target->refresh()->load('twoFactor')));
    }

    public function deactivate(Request $request, string $admin, AdminSessionService $sessions, AdminAccountSecurity $security): JsonResponse
    {
        return $this->changeActive($request, $admin, $sessions, $security, false);
    }

    public function reactivate(Request $request, string $admin, AdminSessionService $sessions, AdminAccountSecurity $security): JsonResponse
    {
        return $this->changeActive($request, $admin, $sessions, $security, true);
    }

    private function changeActive(Request $request, string $admin, AdminSessionService $sessions, AdminAccountSecurity $security, bool $active): JsonResponse
    {
        $target = Admin::query()->findOrFail($admin);
        Gate::forUser($request->user('admin'))->authorize($active ? 'reactivate' : 'deactivate', $target);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        DB::transaction(function () use ($request, $target, $sessions, $security, $active, $data) {
            $actor = $sessions->lockCurrentActor($request);
            $locked = Admin::query()->lockForUpdate()->findOrFail($target->id);
            abort_unless($locked->isAdmin() && $locked->isActive() !== $active, 409);
            $sessions->consumeReauthentication($request);
            $locked->is_active = $active;
            $security->invalidateLocked($locked);
            AdminSecurityEvents::mutation($request, $actor, $active ? 'admin_account_reactivated' : 'admin_account_deactivated',
                $active ? 'admin.reactivated' : 'admin.deactivated', $locked, ['reason' => $data['reason'], 'is_active' => $active]);
        });

        return $this->ok($this->account($target->refresh()->load('twoFactor')));
    }

    public function resend(Request $request, string $admin, AdminSessionService $sessions, AdminInvitationService $invitations): JsonResponse
    {
        $target = Admin::query()->with('twoFactor')->findOrFail($admin);
        Gate::forUser($request->user('admin'))->authorize('resendInvitation', $target);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $invitations->assertDeliveryConfigured();
        $key = 'admin-invitation-issue:'.$target->id;
        abort_if(RateLimiter::tooManyAttempts($key, 3), 429);
        [$invite, $token] = DB::transaction(function () use ($request, $target, $sessions, $invitations, $data) {
            $actor = $sessions->lockCurrentActor($request);
            $locked = Admin::query()->lockForUpdate()->findOrFail($target->id);
            abort_unless($locked->isAdmin() && $locked->isActive()
                && ($locked->recovery_required || ! $locked->hasTwoFactorEnabled()), 409);
            $sessions->consumeReauthentication($request);
            [$invite, $token] = $invitations->issueLocked($locked, $actor,
                $locked->recovery_required ? 'security_recovery' : 'initial_enrollment');
            AdminSecurityEvents::mutation($request, $actor, 'admin_invitation_issued', 'admin.invitation_reissued', $locked, ['reason' => $data['reason']]);

            return [$invite, $token];
        });
        RateLimiter::hit($key, 3600);

        return $this->ok(['invitation' => ['status' => 'issued', 'expires_at' => $invite->expires_at->toIso8601String(),
            'delivery_status' => $invitations->deliver($invite, $token)]]);
    }

    public function resetSecurity(Request $request, string $admin): JsonResponse
    {
        $target = Admin::query()->findOrFail($admin);
        Gate::forUser($request->user('admin'))->authorize('resetSecurity', $target);
        $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);

        return response()->json(['success' => false,
            'message' => 'Remote recovery requires an independently verified identity procedure. Use trusted operator recovery.',
            'code' => 'RECOVERY_VERIFICATION_UNAVAILABLE'], 503);
    }

    private function account(Admin $admin): array
    {
        return [
            'id' => $admin->id, 'full_name' => $admin->full_name, 'username' => $admin->username,
            'email' => $admin->email, 'role' => $admin->role, 'is_active' => $admin->isActive(),
            'enrollment_status' => $this->state($admin), 'two_factor_enabled' => $admin->hasTwoFactorEnabled(),
            'last_login_at' => $admin->last_login_at?->toIso8601String(), 'created_at' => $admin->created_at?->toIso8601String(),
        ];
    }

    private function state(Admin $admin): string
    {
        return ! $admin->isActive() ? 'inactive' : ($admin->recovery_required ? 'recovery_required'
            : ($admin->hasTwoFactorEnabled() ? 'active' : 'pending_enrollment'));
    }

    private function pagination($page): array
    {
        return ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
            'total' => $page->total(), 'last_page' => $page->lastPage()];
    }

    private function ok(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
