<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Moderation\Report;
use App\Policies\Admin\ReportPolicy;
use App\Services\Account\AccountAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Assignment controls case evidence, never historical reviewed_by. */
class ReportAccess
{
    public const TARGETS = ['user', 'tracker', 'entry', 'post', 'comment', 'message', 'creator_profile', 'product', 'product_version'];

    public function targetPermission(string $type): string
    {
        return match ($type) {
            'user' => 'users.warn', 'tracker' => 'trackers.moderate', 'entry' => 'entries.moderate',
            'post' => 'posts.moderate', 'comment' => 'comments.moderate', 'creator_profile' => 'creators.view',
            'product', 'product_version' => 'marketplace.products.view', default => 'reports.review',
        };
    }

    public function eligible(Admin $actor, string $type): bool
    {
        return in_array($type, self::TARGETS, true) && $actor->isActive() && ! $actor->recovery_required
            && $actor->hasTwoFactorEnabled()
            && app(AdminAuthorizationService::class)->hasAllPermissions($actor, [
                'reports.view', 'reports.review', $this->targetPermission($type),
            ]);
    }

    public function scope(Builder $query, Admin $actor): Builder
    {
        Gate::forUser($actor)->authorize('reports.view');
        $types = array_values(array_filter(self::TARGETS, fn ($type) => Gate::forUser($actor)->allows($this->targetPermission($type))));
        $query->whereIn('reportable_type', $types);
        if (! $actor->isSuperAdmin()) {
            $query->whereNull('escalated_at')->where(function ($q) use ($actor) {
                $q->where('assigned_to_admin_id', $actor->id)
                    ->orWhere(fn ($open) => $open->whereNull('assigned_to_admin_id')->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at'))
                    ->orWhere(fn ($closed) => $closed->whereIn('status', ['resolved', 'dismissed'])->where('reviewed_by', $actor->id));
            });
        }

        return $query;
    }

    public function view(Admin $actor, Report $report): void
    {
        abort_unless(app(ReportPolicy::class)->view($actor, $report), 404);
    }

    public function reviewer(Admin $actor, Report $report): void
    {
        Gate::forUser($actor)->authorize('reports.review');
        abort_unless($this->eligible($actor, $report->reportable_type), 403);
        abort_unless(app(ReportPolicy::class)->reviewCase($actor, $report), 409);
    }

    public function summary(Report $report): array
    {
        return ['id' => $report->id, 'target_type' => $report->reportable_type, 'status' => $report->status,
            'priority' => $report->priority, 'assigned_to_admin_id' => $report->assigned_to_admin_id,
            'assignment_state' => $report->assigned_to_admin_id ? 'assigned' : 'unassigned',
            'escalated' => $report->escalated_at !== null, 'created_at' => $report->created_at?->toIso8601String(),
            'queue_age_seconds' => max(0, (int) $report->created_at?->diffInSeconds(now()))];
    }

    public function domainActions(Admin $actor, Report $report): array
    {
        if ($report->reportable_type === 'user') {
            $user = User::find($report->reportable_id);
            $accounts = app(AccountAccess::class);
            if (! $user || $accounts->voluntaryStatus($user)) {
                return [];
            }
            $status = $accounts->status($user);
            $candidates = ($status === 'active' ? ['warning' => 'users.warn', 'temporary_suspension' => 'users.suspend'] : [])
                + (in_array($status, ['active', 'suspended'], true) ? ['permanent_ban' => 'users.ban'] : []);
        } elseif (in_array($report->reportable_type, ['tracker', 'entry', 'post', 'comment'], true)) {
            $table = match ($report->reportable_type) {
                'tracker' => 'trackers', 'entry' => 'entries', 'post' => 'posts', 'comment' => 'comments'
            };
            if (! DB::table($table)->where('id', $report->reportable_id)->when(in_array($table, ['comments', 'entries'], true), fn ($q) => $q->whereNull('deleted_at'))->exists()) {
                return [];
            }
            $existing = app(ModerationContentAccess::class)->actions($report->reportable_type, $report->reportable_id)
                ->where('action_type', ModerationContentAccess::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now())->first();
            $candidates = $existing ? [] : ['restrict_content' => $this->targetPermission($report->reportable_type)];
        } else {
            return [];
        }

        return array_keys(array_filter($candidates, fn ($permission) => Gate::forUser($actor)->allows($permission)));
    }
}
