<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Security\SecurityEvent;
use App\Notifications\AccountModerationNotification;
use App\Services\Account\AccountAccess;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserModerationService
{
    public function __construct(private AccountAccess $accounts, private AdminSessionService $adminSessions) {}

    public function apply(Request $request, User $target, string $operation, array $input): array
    {
        return DB::transaction(function () use ($request, $target, $operation, $input) {
            $actor = $this->adminSessions->lockCurrentActor($request);
            $user = User::query()->lockForUpdate()->findOrFail($target->id);
            Gate::forUser($actor)->authorize('moderate', [$user, $operation]);
            if (in_array($operation, ['restore', 'unban'], true)) {
                $candidate = $this->accounts->actions($user)->lockForUpdate()->findOrFail($input['moderation_action_id']);
                if ($candidate->action_type !== ($operation === 'restore' ? AccountAccess::SUSPENSION : AccountAccess::BAN)) {
                    $this->conflict('INVALID_MODERATION_ACTION', 'The requested restriction is not eligible for this operation.');
                }
                Gate::forUser($actor)->authorize('moderate', [$user, $operation, $candidate]);
            }

            if (! empty($input['report_id'])) {
                $this->authorizeReport($actor, $user, (int) $input['report_id']);
            }
            if (in_array($operation, ['ban', 'unban'], true)) {
                $this->adminSessions->consumeReauthentication($request);
            }

            $key = $input['idempotency_key'] ?? null;
            unset($input['idempotency_key']);
            ksort($input);
            $signature = hash('sha256', json_encode([$operation, $input], JSON_THROW_ON_ERROR));
            $receiptScope = ['admin_id' => $actor->id, 'user_id' => $user->id, 'key_hash' => hash('sha256', $key ?? '')];
            if ($key !== null && $receipt = DB::table('user_moderation_requests')->where($receiptScope)->first()) {
                if (! hash_equals($receipt->request_hash, $signature)) {
                    $this->conflict('IDEMPOTENCY_KEY_REUSED', 'This idempotency key already identifies a different request.');
                }

                return json_decode($receipt->response, true, flags: JSON_THROW_ON_ERROR);
            }

            $before = $this->accounts->status($user);
            $reversal = in_array($operation, ['restore', 'unban'], true);
            $legacySuspension = $operation === 'ban' && $before === 'suspended'
                && $this->accounts->effectiveRestriction($user) === null;
            if ($legacySuspension || $this->accounts->voluntaryStatus($user)
                || (! $reversal && ! $this->canApply($operation, $before))) {
                $this->conflict('INVALID_ACCOUNT_TRANSITION', 'This action conflicts with the current account state.');
            }

            $action = null;
            if ($reversal) {
                $action = $this->accounts->actions($user)->lockForUpdate()->findOrFail($input['moderation_action_id']);
                $type = $operation === 'restore' ? AccountAccess::SUSPENSION : AccountAccess::BAN;
                if ($action->action_type !== $type || ! $this->accounts->effectiveActions()->whereKey($action->id)->exists()) {
                    $this->conflict('INVALID_MODERATION_ACTION', 'The requested restriction is no longer eligible for reversal.');
                }
                Gate::forUser($actor)->authorize('moderate', [$user, $operation, $action]);
            }
            if ($action) {
                $action->forceFill(['status' => 'revoked', 'revoked_by' => $actor->id, 'revoked_at' => now(),
                    'revocation_reason' => $input['reason']])->save();
            } else {
                $action = ModerationAction::forceCreate([
                    'admin_id' => $actor->id, 'target_type' => $user->getMorphClass(), 'target_id' => $user->id,
                    'report_id' => $input['report_id'] ?? null, 'reason' => $input['reason'], 'status' => 'active',
                    'issuer_role' => $actor->role,
                    'action_type' => match ($operation) {
                        'warn' => 'warning', 'suspend' => AccountAccess::SUSPENSION, 'ban' => AccountAccess::BAN,
                    },
                    'starts_at' => now(), 'ends_at' => $operation === 'suspend' ? now()->addDays((int) $input['duration_days']) : null,
                ]);
            }

            $after = $this->accounts->status($user);
            $user->forceFill(['account_status' => $after]);
            $revoked = [];
            if (in_array($operation, ['suspend', 'ban'], true)) {
                $revoked = $this->accounts->invalidateLocked($user);
            } elseif ($user->isDirty('account_status')) {
                $user->save();
            }

            [$event, $message] = match ($operation) {
                'warn' => ['warning_issued', 'Warning issued successfully.'],
                'suspend' => ['suspended', 'User suspended successfully.'],
                'restore' => ['suspension_restored', 'Temporary suspension lifted successfully.'],
                'ban' => ['permanently_banned', 'User permanently banned.'],
                'unban' => ['permanent_ban_reversed', 'Permanent ban reversed successfully.'],
            };
            $this->record($user, $actor, $action, $event, $before, $input['reason'], $request->header('X-Request-ID'));
            if ($operation !== 'warn') {
                $securityEvent = match ($operation) {
                    'suspend' => 'user_account_suspended', 'ban' => 'user_account_banned', default => 'user_account_restriction_removed',
                };
                SecurityEvent::create(['user_id' => $user->id, 'admin_id' => $actor->id, 'event_type' => $securityEvent,
                    'metadata' => ['moderation_action_id' => $action->id, 'account_status' => $after] + $revoked, 'occurred_at' => now()]);
            }

            $response = ['message' => $message, 'data' => [
                'user_id' => $user->id, 'moderation_action_id' => $action->id, 'account_status' => $after,
                'suspended_until' => $this->accounts->effectiveRestriction($user)?->ends_at?->utc()->toIso8601String(),
            ]];
            if ($key !== null) {
                DB::table('user_moderation_requests')->insert($receiptScope + [
                    'request_hash' => $signature, 'response' => json_encode($response, JSON_THROW_ON_ERROR),
                ]);
            }
            $this->notify($user, $action, $event);

            return $response;
        }, 3);
    }

    private function canApply(string $operation, string $status): bool
    {
        return match ($operation) {
            'warn', 'suspend' => $status === 'active',
            'ban' => in_array($status, ['active', 'suspended'], true),
            default => false,
        };
    }

    private function authorizeReport(Admin $actor, User $user, int $id): void
    {
        Gate::forUser($actor)->authorize('reports.view');
        $report = Report::query()->lockForUpdate()->find($id);
        $owner = $report ? match ($report->reportable_type) {
            'user' => $report->reportable_id,
            'tracker', 'post', 'comment', 'creator_profile' => DB::table(match ($report->reportable_type) {
                'tracker' => 'trackers', 'post' => 'posts', 'comment' => 'comments', 'creator_profile' => 'creator_profiles',
            })->where('id', $report->reportable_id)->value('user_id'),
            'entry' => DB::table('entries')->join('trackers', 'trackers.id', '=', 'entries.tracker_id')
                ->where('entries.id', $report->reportable_id)->value('trackers.user_id'),
            'message' => DB::table('messages')->where('id', $report->reportable_id)->value('sender_id'),
            'product', 'product_version' => $this->productOwner($report),
        } : null;
        if ((int) $owner !== $user->id) {
            throw ValidationException::withMessages(['report_id' => 'The report is not available for this account.']);
        }
        app(ReportAccess::class)->reviewer($actor, $report);
    }

    private function productOwner(Report $report): mixed
    {
        $query = DB::table('products')->join('creator_profiles', 'creator_profiles.id', '=', 'products.creator_profile_id');
        if ($report->reportable_type === 'product_version') {
            return $query->join('product_versions', 'product_versions.product_id', '=', 'products.id')
                ->where('product_versions.id', $report->reportable_id)->value('creator_profiles.user_id');
        }

        return $query->where('products.id', $report->reportable_id)->value('creator_profiles.user_id');
    }

    public function expireSuspensions(): int
    {
        $expired = 0;
        $due = ModerationAction::query()->where('target_type', 'user')->where('action_type', AccountAccess::SUSPENSION)
            ->where('status', 'active')->whereNull('revoked_at')->where('ends_at', '<=', now());
        $previous = null;
        do {
            $batch = (clone $due)->when($previous, fn ($query, $cursor) => $query->where(
                fn ($next) => $next->where('ends_at', '>', $cursor->ends_at)
                    ->orWhere(fn ($tie) => $tie->where('ends_at', $cursor->ends_at)->where('id', '>', $cursor->id))
            ))->orderBy('ends_at')->orderBy('id')->limit(100)->get(['id', 'target_id', 'ends_at']);
            foreach ($batch as $candidate) {
                $expired += (int) $this->expire($candidate);
            }
            $previous = $batch->last();
        } while ($batch->count() === 100);

        return $expired;
    }

    private function expire(ModerationAction $candidate): bool
    {
        return DB::transaction(function () use ($candidate) {
            $user = User::query()->lockForUpdate()->find($candidate->target_id);
            $action = $user ? $this->accounts->actions($user)->lockForUpdate()->find($candidate->id) : null;
            if (! $action || $action->status !== 'active' || $action->revoked_at || ! $action->ends_at?->lte(now())) {
                return false;
            }

            $before = $this->accounts->status($user);
            $action->forceFill(['status' => 'expired'])->save();
            $user->forceFill(['account_status' => $this->accounts->status($user)])->save();
            $this->record($user, null, $action, 'suspension_expired', $before, 'Suspension reached its scheduled end.');
            $this->notify($user, $action, 'suspension_expired');

            return true;
        }, 3);
    }

    private function record(
        User $user, ?Admin $actor, ModerationAction $action, string $event, string $before, string $reason, ?string $correlation = null,
    ): void {
        AuditLog::forceCreate([
            'actor_id' => $actor?->id, 'target_type' => $user->getMorphClass(), 'target_id' => $user->id,
            'action' => 'user.'.$event, 'reason' => $reason, 'occurred_at' => now(),
            'request_id' => $correlation && Str::isUuid($correlation) ? $correlation : (string) Str::uuid(),
            'before_data' => ['account_status' => $before],
            'after_data' => ['account_status' => $user->account_status, 'moderation_action_id' => $action->id,
                'starts_at' => $action->starts_at?->utc()->toIso8601String(), 'ends_at' => $action->ends_at?->utc()->toIso8601String()],
        ]);
    }

    private function notify(User $user, ModerationAction $action, string $event): void
    {
        $user->notify(new AccountModerationNotification('user.'.$event, $action->id, $action->ends_at?->utc()->toIso8601String()));
    }

    private function conflict(string $code, string $message): never
    {
        throw new HttpResponseException(response()->json(['success' => false, 'message' => $message, 'code' => $code], 409));
    }
}
