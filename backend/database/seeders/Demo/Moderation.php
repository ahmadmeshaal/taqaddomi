<?php

namespace Database\Seeders\Demo;

use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Security\SecurityEvent;

final class Moderation
{
    public function populate(Dataset $d): void
    {
        $issuer = $d->admins[0];
        $reviewer = $d->admins[2];
        $reports = collect();
        for ($i = 0; $i < $d->count('reports'); $i++) {
            $target = $d->posts[$i % $d->posts->count()];
            $status = ['pending', 'under_review', 'resolved', 'dismissed', 'pending'][$i % 5];
            $closed = in_array($status, ['resolved', 'dismissed'], true);
            $reports->push(Report::factory()->create(['reporter_id' => $d->publicUsers[$i % $d->publicUsers->count()]->id,
                'reportable_type' => 'post', 'reportable_id' => $target->id, 'status' => $status,
                'priority' => ['normal', 'low', 'high', 'urgent'][$i % 4],
                'reason' => $i % 2 ? 'spam' : 'other', 'evidence' => ['note' => 'Synthetic review sample'],
                'reviewed_by' => $status === 'pending' ? null : $reviewer->id,
                'reviewed_at' => $status === 'pending' ? null : $d->ago(3),
                'resolved_at' => $closed ? $d->ago(2) : null, 'resolution_notes' => $closed ? 'Practice review complete.' : null] + $d->stamp(4 + $i % 10)));
        }
        $restricted = $d->users->whereIn('account_status', ['suspended', 'banned'])->values();
        $super = Admin::superAdmins()->active()->whereHas('twoFactor', fn ($q) => $q->whereNotNull('confirmed_at'))->first();
        $reversible = collect();
        $actions = collect();
        for ($i = 0; $i < $d->count('moderation_actions'); $i++) {
            $restrictedUser = $restricted->get($i);
            $user = $restrictedUser ?? $d->publicUsers[$i % $d->publicUsers->count()];
            $type = $restrictedUser ? ($user->isBanned() ? 'ban_account' : 'suspend_account') : ($i % 2 ? 'warning' : 'restrict_posting');
            $status = $restrictedUser ? 'active' : ['revoked', 'expired', 'active'][$i % 3];
            $admin = $type === 'ban_account' ? $super : $issuer;
            $start = $restrictedUser ? 1 : 6;
            $action = ModerationAction::factory()->create(['admin_id' => $admin->id, 'target_type' => 'user', 'target_id' => $user->id,
                'action_type' => $type, 'status' => $status, 'starts_at' => $d->ago($start),
                'ends_at' => $type === 'ban_account' || $type === 'warning' ? null : $d->ago($status === 'expired' ? 2 : -7),
                'revoked_by' => $status === 'revoked' ? $reviewer->id : null, 'revoked_at' => $status === 'revoked' ? $d->ago(1) : null,
                'revocation_reason' => $status === 'revoked' ? 'Reconsidered after review.' : null] + $d->stamp($start));
            if (! $restrictedUser) {
                $reversible->push($action);
            }
            $actions->push($action);
        }
        $unreversed = 0;
        foreach ($reversible->take($d->count('account_appeals')) as $action) {
            $status = $action->status === 'revoked' ? 'approved' : ['pending', 'under_review', 'rejected'][$unreversed++ % 3];
            AccountAppeal::factory()->create(['user_id' => $action->target_id, 'moderation_action_id' => $action->id, 'status' => $status,
                'reviewed_by' => $status === 'pending' ? null : $reviewer->id, 'reviewed_at' => $status === 'pending' ? null : $d->ago(2),
                'resolved_at' => in_array($status, ['approved', 'rejected']) ? $d->ago(1) : null,
                'resolution' => in_array($status, ['approved', 'rejected']) ? 'Practice decision reviewed.' : null] + $d->stamp(3));
        }
        for ($i = 0; $i < $d->count('notifications'); $i++) {
            $person = $i % 8 ? $d->publicUsers[$i % $d->publicUsers->count()] : $issuer;
            $category = ['social', 'messaging', 'reminder', 'security', 'ai', 'creator', 'marketplace', 'subscription', 'moderation', 'appeal', 'system'][$i % 11];
            $person->notifications()->create(['id' => fake()->uuid(), 'type' => 'demo.'.$category,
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
            AuditLog::forceCreate(['actor_id' => $action->admin_id, 'target_type' => 'moderation_action', 'target_id' => $action->id,
                'action' => 'moderation.action_created', 'after_data' => ['action_type' => $action->action_type], 'occurred_at' => $action->created_at]);
        }
        for ($i = $actions->count(); $i < $d->count('audit_logs'); $i++) {
            $report = $reports[$i % $reports->count()];
            AuditLog::forceCreate(['actor_id' => $reviewer->id, 'target_type' => 'report', 'target_id' => $report->id,
                'action' => 'report.viewed', 'reason' => 'Synthetic queue review', 'occurred_at' => $d->ago(1)->addMinutes($i)]);
        }
    }
}
