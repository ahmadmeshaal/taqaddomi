<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\ModerationAction;
use App\Notifications\MarketplaceNotification;
use App\Policies\Admin\MarketplacePolicy;
use App\Services\Creator\CreatorEligibility;
use App\Services\Marketplace\MarketplaceEligibility;
use App\Services\Marketplace\MarketplaceLocks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class MarketplaceManagementService
{
    public function mutate(Request $request, string $kind, int $id, string $operation): array
    {
        $allowed = ['book' => ['restrict', 'restore'], 'product' => ['suspend', 'restore'], 'product_version' => ['review', 'approve', 'reject'], 'purchase' => ['revoke']];
        abort_unless(in_array($operation, $allowed[$kind] ?? [], true), 404);
        $rules = ['reason' => ['required', 'string', 'min:10', 'max:1000']];
        if ($operation === 'restore') {
            $rules['moderation_action_id'] = ['required', 'integer', 'min:1'];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), array_keys($rules)), 422);
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && ! preg_match('/^[A-Za-z0-9._-]{8,128}$/D', $key), 422);

        return DB::transaction(function () use ($request, $kind, $id, $operation, $data, $key) {
            $sessions = app(AdminSessionService::class);
            $actor = $sessions->lockCurrentActor($request);
            $context = app(MarketplaceLocks::class)->acquire($kind, $id);
            $target = match ($kind) {
                'book' => $context['book'], 'product' => $context['product'], 'product_version' => $context['version'], 'purchase' => $context['purchase']
            };
            Gate::forUser($actor)->authorize('operate', [$target, $operation]);
            $eligibility = app(MarketplaceEligibility::class);
            $creator = $context['creator'];
            $action = null;
            if ($kind === 'product_version' && $operation === 'review') {
                abort_unless($target->status === 'pending_review' && $target->submitted_at !== null && $target->submitted_at->lte(now()), 409);
                $previous = $target->assigned_to_admin_id ? Admin::find($target->assigned_to_admin_id) : null;
                abort_if($previous && $previous->id !== $actor->id && app(MarketplacePolicy::class)->operate($previous, $target, 'review'), 409);
            }
            if ($kind === 'product_version' && $operation === 'approve') {
                $artifact = $eligibility->validateApproval($context);
            }
            if ($operation === 'restore') {
                $action = ModerationAction::where('target_type', $kind)->where('target_id', $id)->where('action_type', 'restrict_distribution')
                    ->lockForUpdate()->findOrFail($data['moderation_action_id']);
                abort_unless($actor->isSuperAdmin() && in_array($action->issuer_role, ['admin', 'super_admin'], true), 403);
                Gate::forUser($actor)->authorize('moderation.actions.reverse_permanent');
                abort_unless(app(CreatorEligibility::class)->permits($creator), 409);
                if ($kind === 'product') {
                    abort_unless(! $context['book'] || $eligibility->bookPermits($context['book']), 409);
                    if ($target->publication_status_before_suspension === 'published' || $target->status === 'published') {
                        $approved = $eligibility->approvedVersion($target);
                        abort_unless($approved, 409);
                        $eligibility->validateArtifact($approved, $creator->user_id);
                    }
                }
                $sessions->consumeReauthentication($request);
            }
            if ($kind === 'purchase') {
                abort_unless($target->is_demo, 409);
                abort_unless(($target->status === 'completed' && $target->revoked_at === null) || ($target->status === 'revoked' && $target->revoked_at !== null), 409);
                $sessions->consumeReauthentication($request);
            }
            $scope = ['admin_id' => $actor->id, 'target_type' => 'market_'.($kind === 'product_version' ? 'version' : $kind), 'target_id' => $id, 'key_hash' => hash('sha256', $key ?? '')];
            $canonical = $data;
            ksort($canonical);
            $fingerprint = hash('sha256', json_encode([$operation, $canonical], JSON_THROW_ON_ERROR));
            if ($key !== null && $receipt = DB::table('content_moderation_requests')->where($scope)->first()) {
                abort_unless(hash_equals($receipt->request_hash, $fingerprint), 409);
                $response = json_decode($receipt->response, true, flags: JSON_THROW_ON_ERROR);
                abort_unless($target->status === $response['status'], 409);
                if ($kind === 'product_version') {
                    abort_unless((int) $target->assigned_to_admin_id === $actor->id, 409);
                }
                if (isset($response['restricted'])) {
                    abort_unless($eligibility->restrictions($kind, $id)->exists() === $response['restricted'], 409);
                    $recorded = ModerationAction::findOrFail($response['moderation_action_id']);
                    abort_unless($operation === 'restore' ? $recorded->revoked_at !== null : $recorded->status === 'active' && $recorded->revoked_at === null, 409);
                }

                return $response;
            }
            $before = ['status' => $target->status];
            $changed = true;
            if ($kind === 'product_version') {
                abort_unless($target->status === 'pending_review' && $target->submitted_at !== null && $target->submitted_at->lte(now()), 409);
                if ($operation === 'review') {
                    $changed = (int) $target->assigned_to_admin_id !== $actor->id;
                    if ($changed) {
                        $target->forceFill(['assigned_to_admin_id' => $actor->id, 'assigned_at' => now()])->save();
                    }
                } else {
                    $values = ['status' => $operation === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $actor->id, 'reviewed_at' => now(),
                        'rejection_reason' => $operation === 'reject' ? $data['reason'] : null];
                    if ($operation === 'approve') {
                        $values += ['approved_file_checksum' => $artifact->checksum, 'approved_book_revision' => $context['book']?->revision];
                    }
                    $target->forceFill($values)->save();
                }
                $event = 'marketplace.version_'.match ($operation) {
                    'review' => 'reviewed', 'approve' => 'approved', 'reject' => 'rejected'
                };
            } elseif ($kind === 'purchase') {
                abort_unless(in_array($target->status, ['completed', 'revoked'], true), 409);
                $changed = $target->status === 'completed' && $target->revoked_at === null;
                if ($changed) {
                    $target->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();
                }
                $event = 'marketplace.purchase_revoked';
            } else {
                $restrictions = $eligibility->restrictions($kind, $id);
                if ($operation === 'restore') {
                    abort_unless((clone $restrictions)->whereKey($action->id)->exists(), 409);
                    $action->forceFill(['status' => 'revoked', 'revoked_by' => $actor->id, 'revoked_at' => now(), 'revocation_reason' => $data['reason']])->save();
                    if ($kind === 'product' && ! $restrictions->exists()) {
                        abort_unless($target->status === 'suspended' && in_array($target->publication_status_before_suspension, ['draft', 'published', 'unpublished'], true), 409);
                        $target->forceFill(['status' => $target->publication_status_before_suspension, 'publication_status_before_suspension' => null])->save();
                    }
                } else {
                    $action = $restrictions->lockForUpdate()->first();
                    $changed = $action === null;
                    if ($changed) {
                        if ($kind === 'product') {
                            abort_unless(in_array($target->status, ['draft', 'published', 'unpublished'], true), 409);
                            $target->forceFill(['publication_status_before_suspension' => $target->status, 'status' => 'suspended'])->save();
                        }
                        $action = ModerationAction::forceCreate(['admin_id' => $actor->id, 'issuer_role' => $actor->role, 'target_type' => $kind,
                            'target_id' => $id, 'action_type' => 'restrict_distribution', 'reason' => $data['reason'], 'status' => 'active', 'starts_at' => now()]);
                    }
                }
                $event = $kind === 'book' ? 'book.'.($operation === 'restore' ? 'restriction_restored' : 'restricted')
                    : 'marketplace.product_'.($operation === 'restore' ? 'restored' : 'suspended');
            }
            if ($changed) {
                $after = ['status' => $target->status] + ($action ? ['moderation_action_id' => $action->id] : []);
                $this->record($actor->id, $kind, $id, $event, $before, $after, $data['reason']);
                if ($operation !== 'review') {
                    $recipient = $kind === 'purchase' ? $context['users']->get($target->buyer_id) : $creator->user;
                    $recipient?->notify(new MarketplaceNotification($event, $kind, $id));
                }
            }
            $response = ['id' => $id, 'status' => $target->status];
            if ($action) {
                $response += ['moderation_action_id' => $action->id, 'restricted' => $eligibility->restrictions($kind, $id)->exists()];
            }
            if ($key !== null) {
                DB::table('content_moderation_requests')->insert($scope + ['request_hash' => $fingerprint, 'response' => json_encode($response, JSON_THROW_ON_ERROR)]);
            }

            return $response;
        }, 3);
    }

    public function record(int $actor, string $kind, int $id, string $event, array $before, array $after, ?string $reason = null): void
    {
        AuditLog::forceCreate(['actor_id' => $actor, 'target_type' => $kind, 'target_id' => $id, 'action' => $event,
            'before_data' => $before, 'after_data' => $after, 'reason' => $reason, 'request_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }
}
