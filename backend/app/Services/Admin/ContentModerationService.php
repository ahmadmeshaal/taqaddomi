<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\ModerationAction;
use App\Models\Social\Comment;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Notifications\AccountModerationNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ContentModerationService
{
    public function apply(Request $request, string $type, int $id, string $operation): array
    {
        abort_unless(in_array($type, ['tracker', 'entry', 'post', 'comment'], true) && in_array($operation, ['restrict', 'restore'], true), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000'],
            'report_id' => ['sometimes', 'integer', 'min:1'],
            'moderation_action_id' => [$operation === 'restore' ? 'required' : 'prohibited', 'integer', 'min:1']]);
        abort_if(array_diff(array_keys($request->all()), array_keys($data)) !== [], 422);
        $key = $request->header('Idempotency-Key');
        ksort($data);
        abort_if($key !== null && (! preg_match('/^[A-Za-z0-9._-]{8,128}$/D', $key)), 422);

        return DB::transaction(function () use ($request, $type, $id, $operation, $data, $key) {
            $sessions = app(AdminSessionService::class);
            $actor = $sessions->lockCurrentActor($request);
            Gate::forUser($actor)->authorize(app(ModerationContentAccess::class)->permissionPrefix($type).'.moderate');
            if (in_array($type, ['post', 'comment'], true)) {
                [$target, $owner] = app(SocialContentLocks::class)->lock($type, $id);
                abort_if($target instanceof Comment && $target->trashed(), 409);
            } else {
                $entry = $type === 'entry' ? Entry::findOrFail($id) : null;
                $trackerId = $entry?->tracker_id ?? $id;
                $ownerId = Tracker::whereKey($trackerId)->value('user_id');
                $owner = User::query()->lockForUpdate()->findOrFail($ownerId);
                $tracker = Tracker::query()->lockForUpdate()->findOrFail($trackerId);
                $target = $entry ? Entry::query()->lockForUpdate()->findOrFail($id) : $tracker;
                abort_if($entry && $target->tracker_id !== $tracker->id, 409);
            }
            $access = app(ModerationContentAccess::class);
            Gate::forUser($actor)->authorize('moderate', [$target, $request]);
            $report = $access->report($request, $target, true);
            abort_unless($report || $access->publicVisibility($target), 403);
            $restoreAction = null;
            if ($operation === 'restore') {
                Gate::forUser($actor)->authorize('moderation.actions.reverse_temporary');
                $restoreAction = $access->actions($type, $id)->where('action_type', ModerationContentAccess::RESTRICTION)
                    ->lockForUpdate()->findOrFail($data['moderation_action_id']);
                abort_unless($restoreAction->issuer_role === 'admin'
                    || ($restoreAction->issuer_role === 'super_admin' && $actor->isSuperAdmin()), 403);
                if ($restoreAction->issuer_role === 'super_admin') {
                    Gate::forUser($actor)->authorize('moderation.actions.reverse_permanent');
                    $sessions->consumeReauthentication($request);
                }
            }
            $scope = ['admin_id' => $actor->id, 'target_type' => $type, 'target_id' => $id, 'key_hash' => hash('sha256', $key ?? '')];
            $signature = hash('sha256', json_encode([$operation, $data], JSON_THROW_ON_ERROR));
            if ($key !== null && $receipt = DB::table('content_moderation_requests')->where($scope)->first()) {
                abort_unless(hash_equals($receipt->request_hash, $signature), 409);

                return json_decode($receipt->response, true, flags: JSON_THROW_ON_ERROR);
            }
            $actions = $access->actions($type, $id)->where('action_type', ModerationContentAccess::RESTRICTION);
            $before = $access->restricted($target);
            $changed = true;
            if ($operation === 'restore') {
                $action = $restoreAction;
                abort_unless((clone $actions)->whereKey($action->id)->whereNull('revoked_at')->effectiveAt(now())->exists(), 409);
                $action->forceFill(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->id, 'revocation_reason' => $data['reason']])->save();
            } else {
                $action = (clone $actions)->whereNull('revoked_at')->effectiveAt(now())->lockForUpdate()->first();
                if ($action) {
                    $changed = false;
                } else {
                    $action = ModerationAction::forceCreate(['admin_id' => $actor->id, 'issuer_role' => $actor->role,
                        'target_type' => $type, 'target_id' => $id, 'action_type' => ModerationContentAccess::RESTRICTION,
                        'reason' => $data['reason'], 'report_id' => $report?->id, 'starts_at' => now(), 'status' => 'active']);
                }
            }
            $event = $type.'.'.($operation === 'restrict' ? 'restricted' : 'restriction_restored');
            if ($changed) {
                AuditLog::forceCreate(['actor_id' => $actor->id, 'action' => $event, 'target_type' => $type,
                    'target_id' => $id, 'reason' => $data['reason'],
                    'before_data' => ['restricted' => $before],
                    'after_data' => ['moderation_action_id' => $action->id, 'restricted' => $access->restricted($target),
                        'report_id' => $report?->id], 'request_id' => Str::uuid()->toString(), 'occurred_at' => now()]);
                $owner?->notify(new AccountModerationNotification($event, $action->id, null, $type, $id, $data['reason']));
            }
            $response = ['moderation_action_id' => $action->id, 'restricted' => $access->restricted($target)];
            if (in_array($type, ['post', 'comment'], true)) {
                $response += ['directly_restricted' => $access->directlyRestricted($target),
                    'distribution_eligible' => $access->publicContent($target)];
            }
            if ($key !== null) {
                DB::table('content_moderation_requests')->insert($scope + ['request_hash' => $signature, 'response' => json_encode($response, JSON_THROW_ON_ERROR)]);
            }

            return $response;
        }, 3);
    }
}
