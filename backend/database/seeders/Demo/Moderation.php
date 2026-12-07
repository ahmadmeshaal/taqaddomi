<?php

namespace Database\Seeders\Demo;

use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Messaging\Message;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Security\SecurityEvent;
use App\Notifications\AccountModerationNotification;
use App\Notifications\AppealWorkflowNotification;
use App\Notifications\CreatorManagementNotification;
use App\Notifications\MarketplaceNotification;
use App\Notifications\SubscriptionManagementNotification;

final class Moderation
{
    public function populate(Dataset $d): void
    {
        $issuer = Admin::superAdmins()->sole();
        $reviewer = $issuer;
        $reports = collect();
        $privateMessages = Message::where('created_at', '<=', $d->ago(3))->with('conversation')->orderBy('id')->limit(100)->get();
        for ($i = 0; $i < $d->count('reports'); $i++) {
            $private = $i % 10 === 0 && $privateMessages->isNotEmpty();
            $target = $private ? $privateMessages[$i % $privateMessages->count()] : $d->posts[$i % $d->posts->count()];
            $owner = $private ? $target->sender_id : $target->user_id;
            $reporter = $d->publicUsers[$i % $d->publicUsers->count()];
            if ($private) {
                $reporter = $d->publicUsers->firstWhere('id', $target->conversation->created_by === $owner ? $target->conversation->requested_to : $target->conversation->created_by);
            }
            if ($reporter->id === $owner) {
                $reporter = $d->publicUsers[($i + 1) % $d->publicUsers->count()];
            }
            $status = ['pending', 'under_review', 'resolved', 'dismissed', 'pending'][$i % 5];
            $escalated = $status === 'under_review' && $i % 2;
            if ($escalated) {
                $status = 'pending';
            }
            $closed = in_array($status, ['resolved', 'dismissed'], true);
            $reports->push(Report::factory()->create(['reporter_id' => $reporter->id,
                'reportable_type' => $private ? 'message' : 'post', 'reportable_id' => $target->id, 'status' => $status,
                'priority' => ['normal', 'low', 'high', 'urgent'][$i % 4],
                'assigned_to_admin_id' => $status === 'under_review' ? $reviewer->id : null,
                'assigned_by_admin_id' => $status === 'under_review' ? $issuer->id : null,
                'assigned_at' => $status === 'under_review' ? $d->ago($private ? 1 : 3) : null,
                'escalated_by_admin_id' => $escalated ? $issuer->id : null,
                'escalated_at' => $escalated ? $d->ago($private ? 1 : 3) : null,
                'escalation_reason' => $escalated ? 'Synthetic case for senior review.' : null,
                'reason' => $i % 2 ? 'spam' : 'other', 'evidence' => ['note' => 'Synthetic review sample'],
                'reviewed_by' => $status === 'pending' ? null : $reviewer->id,
                'reviewed_at' => $status === 'pending' ? null : $d->ago($private ? 1 : 3),
                'resolved_at' => $closed ? $d->ago($private ? 0 : 2) : null, 'resolution_notes' => $closed ? 'Practice review complete.' : null] + $d->stamp($private ? 2 : 4 + $i % 10)));
        }
        $restricted = $d->users->whereIn('account_status', ['suspended', 'banned'])->values();
        $super = Admin::superAdmins()->active()->whereHas('twoFactor', fn ($q) => $q->whereNotNull('confirmed_at'))->first();
        $reversible = collect();
        $actions = collect();
        for ($i = 0; $i < $d->count('moderation_actions'); $i++) {
            $restrictedUser = $restricted->get($i);
            $user = $restrictedUser ?? $d->publicUsers[$i % $d->publicUsers->count()];
            $type = $restrictedUser ? ($user->isBanned() ? 'ban_account' : 'suspend_account') : ($i % 2 ? 'warning' : 'restrict_posting');
            $postReports = $reports->where('reportable_type', 'post')->whereNull('escalated_at')->values();
            $contentReport = ! $restrictedUser && $i >= $d->count('moderation_actions') - max(1, intdiv($d->count('moderation_actions'), 10)) ? $postReports[$i % $postReports->count()] : null;
            if ($contentReport) {
                $type = 'restrict_distribution';
                $contentReport->forceFill(['status' => 'resolved', 'assigned_to_admin_id' => null,
                    'reviewed_by' => $issuer->id, 'reviewed_at' => $d->ago(1), 'resolved_at' => $d->ago(1), 'resolution_notes' => 'Synthetic exact-target distribution decision.'])->save();
            }
            $status = $restrictedUser ? 'active' : ['revoked', 'expired', 'active'][$i % 3];
            $admin = $type === 'ban_account' ? $super : $issuer;
            $start = $restrictedUser || $contentReport ? 1 : 6;
            $action = ModerationAction::factory()->create(['admin_id' => $admin->id, 'target_type' => $contentReport ? 'post' : 'user', 'target_id' => $contentReport?->reportable_id ?? $user->id,
                'report_id' => $contentReport?->id,
                'issuer_role' => $admin->role,
                'action_type' => $type, 'status' => $status, 'starts_at' => $d->ago($start),
                'ends_at' => $type === 'ban_account' || $type === 'warning' ? null : $d->ago($status === 'expired' ? 2 : -7),
                'revoked_by' => $status === 'revoked' ? $reviewer->id : null, 'revoked_at' => $status === 'revoked' ? $d->ago(1) : null,
                'revocation_reason' => $status === 'revoked' ? 'Reconsidered after review.' : null] + $d->stamp($start));
            if (! $restrictedUser && ! $contentReport) {
                $reversible->push($action);
            }
            $actions->push($action);
        }
        $unreversed = 0;
        foreach ($reversible->take($d->count('account_appeals')) as $action) {
            $status = $action->status === 'revoked' ? 'approved' : ['pending', 'under_review', 'rejected'][$unreversed++ % 3];
            AccountAppeal::factory()->create(['user_id' => $action->target_id, 'moderation_action_id' => $action->id, 'status' => $status,
                'assigned_to_admin_id' => $status === 'under_review' ? $reviewer->id : null,
                'assigned_by_admin_id' => $status === 'under_review' ? $issuer->id : null,
                'assigned_at' => $status === 'under_review' ? $d->ago(2) : null,
                'reviewed_by' => in_array($status, ['approved', 'rejected']) ? $reviewer->id : null, 'reviewed_at' => in_array($status, ['approved', 'rejected']) ? $d->ago(1) : null,
                'resolved_at' => in_array($status, ['approved', 'rejected']) ? $d->ago(1) : null,
                'resolution' => in_array($status, ['approved', 'rejected']) ? 'Practice decision reviewed.' : null] + $d->stamp(3));
        }
        for ($i = 0; $i < $d->count('notifications') - $d->publicUsers->count() - 6; $i++) {
            $person = $d->publicUsers[$i % $d->publicUsers->count()];
            $category = ['reminder', 'security', 'creator', 'marketplace', 'subscription', 'moderation', 'appeal'][$i % 7];
            $type = ['reminder' => 'demo.reminder', 'security' => 'demo.security', 'creator' => CreatorManagementNotification::class, 'marketplace' => MarketplaceNotification::class, 'subscription' => SubscriptionManagementNotification::class, 'moderation' => AccountModerationNotification::class, 'appeal' => AppealWorkflowNotification::class][$category];
            $person->notifications()->create(['id' => $d->uuid('notification', $i), 'type' => $type,
                'data' => ['category' => $category, 'event' => 'practice_update'], 'read_at' => $i % 2 ? null : $d->ago(1)] + $d->stamp(2 + $i % 6));
        }
        for ($i = 0; $i < $d->count('security_events'); $i++) {
            $events = ['user_login_success', 'user_login_failed', 'user_logout', 'user_password_changed',
                'admin_login_success', 'admin_login_failed', 'admin_2fa_failed', 'admin_session_revoked'];
            $adminEvent = $i % 8 >= 4;
            SecurityEvent::create(['user_id' => $adminEvent ? null : $d->publicUsers[$i % $d->publicUsers->count()]->id,
                'admin_id' => $adminEvent ? $issuer->id : null, 'event_type' => $events[$i % 8], 'ip_address' => '192.0.2.'.(1 + $i % 250),
                'metadata' => ['synthetic' => true], 'occurred_at' => $d->ago($i % 65)]);
        }
        foreach ($actions as $action) {
            AuditLog::forceCreate(['actor_id' => $action->admin_id, 'target_type' => $action->target_type, 'target_id' => $action->target_id,
                'action' => match ($action->action_type) {
                    'suspend_account' => 'user.suspended', 'ban_account' => 'user.permanently_banned', 'warning' => 'user.warning_issued', 'restrict_distribution' => 'report.moderation_action_applied', default => 'user.restricted'
                },
                'after_data' => ['action_type' => $action->action_type, 'moderation_action_id' => $action->id], 'occurred_at' => $action->created_at]);
        }
        for ($i = $actions->count(); $i < $d->count('audit_logs') - 4; $i++) {
            $report = $reports[$i % $reports->count()];
            AuditLog::forceCreate(['actor_id' => $reviewer->id, 'target_type' => 'report', 'target_id' => $report->id,
                'action' => 'report.viewed', 'reason' => 'Synthetic queue review', 'occurred_at' => $d->ago(1)->addMinutes($i)]);
        }
    }
}
