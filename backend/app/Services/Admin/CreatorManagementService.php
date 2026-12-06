<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use App\Notifications\CreatorManagementNotification;
use App\Policies\Admin\CreatorManagementPolicy;
use App\Services\Creator\CreatorEligibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class CreatorManagementService
{
    public function mutate(Request $request, string $kind, int $id, string $operation): array
    {
        $application = $kind === 'creator_application';
        abort_unless(($application && in_array($operation, ['review', 'approve', 'reject'], true))
            || ($kind === 'creator_profile' && in_array($operation, ['suspend', 'restore', 'revoke'], true)), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        abort_if(array_diff(array_keys($request->all()), ['reason']), 422);
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && ! preg_match('/^[A-Za-z0-9._-]{8,128}$/D', $key), 422);

        return DB::transaction(function () use ($request, $kind, $id, $operation, $application, $data, $key) {
            $sessions = app(AdminSessionService::class);
            $actor = $sessions->lockCurrentActor($request);
            Gate::forUser($actor)->authorize('creators.view');
            $policy = app(CreatorManagementPolicy::class);
            $model = $application ? CreatorApplication::class : CreatorProfile::class;
            $reference = $model::findOrFail($id);
            $owner = $reference->user_id === null ? null : User::query()->lockForUpdate()->find($reference->user_id);
            $target = $model::query()->lockForUpdate()->findOrFail($id);
            abort_unless($target->user_id === $reference->user_id, 409);
            $eligibility = app(CreatorEligibility::class);
            $profile = $application ? CreatorProfile::where('user_id', $target->user_id)->lockForUpdate()->first() : $target;
            if ($application) {
                abort_unless($policy->reviewer($actor), 403);
                if ($operation === 'review') {
                    abort_unless($target->status === 'pending', 409);
                    $previous = $target->assigned_to_admin_id ? Admin::find($target->assigned_to_admin_id) : null;
                    abort_if($previous && $previous->id !== $actor->id && $policy->reviewer($previous), 409);
                } else {
                    Gate::forUser($actor)->authorize('resolve', $target);
                }
                if ($operation === 'approve') {
                    abort_unless($eligibility->accountEligible($owner) && trim($target->expertise) !== '' && trim($target->experience) !== '', 409);
                }
            } else {
                Gate::forUser($actor)->authorize('manage', [$target, $operation]);
                if ($operation === 'restore') {
                    abort_unless($eligibility->accountEligible($owner) && $target->approved_at?->lte(now()), 409);
                }
                if ($operation === 'revoke') {
                    $sessions->consumeReauthentication($request);
                }
            }
            $scope = ['admin_id' => $actor->id, 'target_type' => $kind, 'target_id' => $id, 'key_hash' => hash('sha256', $key ?? '')];
            $hash = hash('sha256', json_encode([$operation, $data], JSON_THROW_ON_ERROR));
            if ($key !== null && $receipt = DB::table('content_moderation_requests')->where($scope)->first()) {
                abort_unless(hash_equals($receipt->request_hash, $hash), 409);
                $expected = match ($operation) {
                    'review' => 'pending', 'approve' => 'approved', 'reject' => 'rejected', 'suspend' => 'suspended', 'restore' => 'active', 'revoke' => 'revoked'
                };
                abort_unless($target->status === $expected, 409);
                if ($application && $operation !== 'review') {
                    abort_unless((int) $target->reviewed_by === $actor->id, 409);
                }
                if ($operation === 'approve') {
                    abort_unless($profile && $profile->status === 'active', 409);
                }

                return json_decode($receipt->response, true, flags: JSON_THROW_ON_ERROR);
            }
            $before = $application ? app(CreatorReadService::class)->applicationSummary($target) : ['status' => $target->status];
            $event = match ($operation) {
                'review' => 'reviewed', 'approve' => 'approved', 'reject' => 'rejected', 'suspend' => 'suspended', 'restore' => 'restored', 'revoke' => 'revoked'
            };
            if ($application) {
                abort_unless($target->status === 'pending', 409);
                if ($operation === 'review') {
                    if ((int) $target->assigned_to_admin_id !== $actor->id) {
                        $target->forceFill(['assigned_to_admin_id' => $actor->id, 'assigned_at' => now()]);
                    }
                } else {
                    if ($operation === 'approve') {
                        // Existing suspended/revoked profiles require their own lifecycle; applications cannot bypass them.
                        abort_if($profile !== null, 409);
                        $profile = CreatorProfile::forceCreate(['user_id' => $owner->id, 'expertise' => $target->expertise,
                            'professional_bio' => null, 'public_author_name' => $owner->username, 'status' => 'active', 'approved_at' => now()]);
                    }
                    $target->forceFill(['status' => $operation === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $actor->id,
                        'reviewed_at' => now(), 'rejection_reason' => $operation === 'reject' ? $data['reason'] : null]);
                }
            } else {
                abort_unless(in_array($target->status, ['active', 'suspended', 'revoked'], true), 409);
                abort_if($target->status === 'revoked' && $operation !== 'revoke', 409);
                $target->forceFill(['status' => match ($operation) {
                    'suspend' => 'suspended', 'restore' => 'active', 'revoke' => 'revoked'
                }]);
            }
            if ($target->isDirty()) {
                $target->save();
                $after = ['status' => $target->status] + ($application ? ['assigned_to_admin_id' => $target->assigned_to_admin_id,
                    'creator_profile_id' => $operation === 'approve' ? $profile->id : null] : []);
                $this->record($actor->id, $kind, $id, $event, $before, $after, $data['reason']);
                if ($operation !== 'review') {
                    $owner?->notify(new CreatorManagementNotification(($application ? 'creator_application.' : 'creator.').$event, $kind, $id));
                }
            }
            $response = $application ? app(CreatorReadService::class)->applicationSummary($target)
                : ['id' => $target->id, 'status' => $target->status, 'commercially_eligible' => $eligibility->permits($target->unsetRelation('user'))];
            if ($operation === 'approve') {
                $response['creator_profile_id'] = $profile->id;
            }
            if ($key !== null) {
                DB::table('content_moderation_requests')->insert($scope + ['request_hash' => $hash, 'response' => json_encode($response, JSON_THROW_ON_ERROR)]);
            }

            return $response;
        }, 3);
    }

    public function record(int $actor, string $kind, int $id, string $event, array $before, array $after, ?string $reason = null): void
    {
        AuditLog::forceCreate(['actor_id' => $actor, 'target_type' => $kind, 'target_id' => $id,
            'action' => ($kind === 'creator_application' ? 'creator_application.' : 'creator.').$event,
            'before_data' => $before, 'after_data' => $after, 'reason' => $reason, 'request_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }
}
