<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\ModerationAction;
use App\Notifications\AppealWorkflowNotification;
use App\Policies\Admin\AccountAppealPolicy;
use App\Services\Account\AccountAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AppealWorkflowService
{
    public function apply(Request $request, int $id, string $operation): array
    {
        abort_unless(in_array($operation, ['claim', 'assign', 'release', 'escalate', 'approve', 'reject'], true), 404);
        $decision = in_array($operation, ['approve', 'reject'], true);
        $rules = $decision ? ['resolution' => ['required', 'string', 'min:10', 'max:1000']]
            : ['reason' => [$operation === 'claim' ? 'sometimes' : 'required', 'string', 'min:10', 'max:1000']];
        if ($operation === 'assign') {
            $rules['admin_id'] = ['required', 'integer', 'min:1'];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), array_keys($rules)), 422);
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && ! preg_match('/^[A-Za-z0-9._-]{8,128}$/D', $key), 422);

        return DB::transaction(function () use ($request, $id, $operation, $decision, $data, $key) {
            $sessions = app(AdminSessionService::class);
            $actor = $sessions->lockCurrentActor($request);
            $policy = app(AccountAppealPolicy::class);
            Gate::forUser($actor)->authorize('appeals.review');
            abort_unless($policy->eligible($actor), 403);
            abort_if($operation === 'assign' && ! $actor->isSuperAdmin(), 403);
            $reviewer = $operation === 'assign' ? Admin::query()->lockForUpdate()->findOrFail($data['admin_id']) : $actor;
            $reads = app(AppealReadService::class);
            $reference = AccountAppeal::findOrFail($id);
            $user = null;
            if ($decision) {
                // Match direct account restoration: actor, user, action, then appeal/receipt.
                $user = User::query()->lockForUpdate()->findOrFail($reference->user_id);
                $action = ModerationAction::query()->lockForUpdate()->findOrFail($reference->moderation_action_id);
            }
            $appeal = AccountAppeal::query()->lockForUpdate()->findOrFail($id);
            $action ??= $appeal->moderationAction;
            abort_unless($action, 404);
            $reads->assertAssociation($appeal, $action, $reference->user_id);
            if ($operation !== 'claim') {
                $reads->find($actor, $id);
            }
            abort_if($appeal->escalated_at !== null && ! $actor->isSuperAdmin(), 403);
            if (! $decision) {
                abort_unless(in_array($appeal->status, ['pending', 'under_review'], true) && $appeal->resolved_at === null, 409);
            }
            if ($operation === 'claim') {
                abort_if($appeal->assigned_to_admin_id !== null && (int) $appeal->assigned_to_admin_id !== $actor->id, 409);
            }
            if ($operation === 'assign') {
                abort_unless($policy->eligible($reviewer) && ($appeal->escalated_at === null || $reviewer->isSuperAdmin()), 422);
            }
            if ($decision) {
                abort_unless(in_array($action->action_type, [AccountAccess::SUSPENSION, AccountAccess::BAN], true), 409);
                Gate::forUser($actor)->authorize('resolve', [$appeal, $action, $operation === 'approve']);
                abort_unless((int) $appeal->assigned_to_admin_id === $actor->id, 409);
            }
            if (in_array($operation, ['release', 'escalate'], true)) {
                abort_unless($actor->isSuperAdmin() || (int) $appeal->assigned_to_admin_id === $actor->id, 403);
            }
            $scope = ['admin_id' => $actor->id, 'target_type' => 'appeal', 'target_id' => $id, 'key_hash' => hash('sha256', $key ?? '')];
            $canonical = $data;
            ksort($canonical);
            $hash = hash('sha256', json_encode([$operation, $canonical], JSON_THROW_ON_ERROR));
            if ($key !== null && $receipt = DB::table('content_moderation_requests')->where($scope)->first()) {
                abort_unless(hash_equals($receipt->request_hash, $hash), 409);
                if ($decision) {
                    abort_unless($appeal->status === ($operation === 'approve' ? 'approved' : 'rejected') && (int) $appeal->reviewed_by === $actor->id, 409);
                }
                if ($operation === 'approve' && $action->action_type === AccountAccess::BAN) {
                    $sessions->consumeReauthentication($request);
                }

                return json_decode($receipt->response, true, flags: JSON_THROW_ON_ERROR);
            }
            abort_unless(in_array($appeal->status, ['pending', 'under_review'], true) && $appeal->resolved_at === null, 409);
            $before = $reads->summary($appeal);
            $reason = $data['resolution'] ?? $data['reason'] ?? null;
            if ($decision) {
                abort_unless($policy->review($actor, $appeal), 409);
                if ($operation === 'approve') {
                    abort_unless(app(AccountAccess::class)->effectiveActions()->whereKey($action->id)->exists(), 409);
                    $domain = Request::create('/api/v1/admin/appeals/'.$id.'/approve', 'POST', ['reason' => $reason]);
                    $domain->setUserResolver($request->getUserResolver());
                    $domain->setLaravelSession($request->session());
                    // Appeal receipts own retries; no caller key can alias a direct domain receipt.
                    app(ReportModerationDispatcher::class)->reverse($domain, $action->id);
                }
                $appeal->forceFill(['status' => $operation === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $actor->id,
                    'reviewed_at' => now(), 'resolved_at' => now(), 'resolution' => $reason]);
            } else {
                abort_unless(in_array($action->action_type, [AccountAccess::SUSPENSION, AccountAccess::BAN], true), 409);
                switch ($operation) {
                    case 'claim':
                    case 'assign':
                        abort_unless($policy->eligible($reviewer) && ($appeal->escalated_at === null || $reviewer->isSuperAdmin()), 422);
                        abort_if($operation === 'claim' && $appeal->assigned_to_admin_id !== null && (int) $appeal->assigned_to_admin_id !== $actor->id, 409);
                        if ((int) $appeal->assigned_to_admin_id !== $reviewer->id || $appeal->status !== 'under_review') {
                            $appeal->forceFill(['status' => 'under_review', 'assigned_to_admin_id' => $reviewer->id, 'assigned_by_admin_id' => $actor->id, 'assigned_at' => now()]);
                        }
                        break;
                    case 'release':
                        abort_unless($appeal->status === 'under_review' && $appeal->assigned_to_admin_id !== null, 409);
                        $appeal->forceFill(['status' => 'pending', 'assigned_to_admin_id' => null, 'assigned_by_admin_id' => null, 'assigned_at' => null]);
                        break;
                    case 'escalate':
                        abort_unless($policy->review($actor, $appeal), 409);
                        if ($appeal->escalated_at === null) {
                            $appeal->forceFill(['status' => 'pending', 'assigned_to_admin_id' => null, 'assigned_by_admin_id' => null, 'assigned_at' => null,
                                'escalated_at' => now(), 'escalated_by_admin_id' => $actor->id, 'escalation_reason' => $reason]);
                        }
                }
            }
            if ($appeal->isDirty()) {
                $appeal->save();
                $event = match ($operation) {
                    'claim' => 'claimed', 'assign' => 'assigned', 'release' => 'released', 'escalate' => 'escalated', 'approve' => 'approved', 'reject' => 'rejected'
                };
                $after = $reads->summary($appeal);
                if ($decision) {
                    $after['decision_seconds'] = max(0, (int) $appeal->created_at->diffInSeconds(now()));
                }
                $this->record($actor->id, $appeal, $event, $before, $after, $reason);
                if ($decision) {
                    $user->notify(new AppealWorkflowNotification($id, 'appeal_'.$event));
                } elseif (in_array($operation, ['claim', 'assign'], true)) {
                    $reviewer->notify(new AppealWorkflowNotification($id, 'appeal_assigned'));
                } elseif ($operation === 'escalate') {
                    Admin::where('role', 'super_admin')->where('is_active', true)->get()->filter(fn ($admin) => $policy->eligible($admin))
                        ->each(fn ($admin) => $admin->notify(new AppealWorkflowNotification($id, 'appeal_escalated')));
                }
            }
            $response = $reads->summary($appeal);
            if ($key !== null) {
                DB::table('content_moderation_requests')->insert($scope + ['request_hash' => $hash, 'response' => json_encode($response, JSON_THROW_ON_ERROR)]);
            }

            return $response;
        }, 3);
    }

    public function record(int $actor, AccountAppeal $appeal, string $event, array $before, array $after, ?string $reason = null): void
    {
        AuditLog::forceCreate(['actor_id' => $actor, 'target_type' => 'account_appeal', 'target_id' => $appeal->id,
            'action' => 'appeal.'.$event, 'before_data' => $before, 'after_data' => $after,
            'reason' => $reason, 'request_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }
}
