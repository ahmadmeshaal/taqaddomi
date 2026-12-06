<?php

namespace App\Services\Admin;

use App\Services\Admin\Dashboard\AnalyticsPeriod;
use App\Services\Admin\Dashboard\AnalyticsQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SecurityMonitoring
{
    private const ACTIONS = [
        'admin.created', 'admin.updated', 'admin.reactivated', 'admin.deactivated', 'admin.invitation_reissued',
        'admin.enrollment_completed', 'admin.2fa_reset', 'admin.security_invalidated', 'admin.session_revoked',
        'admin.all_sessions_revoked', 'admin.other_sessions_revoked', 'admin.recovery_codes_regenerated',
        'ai.settings.updated', 'ai.feature.updated', 'notifications.broadcast.created', 'notifications.broadcast.cancelled',
        'appeal.claimed', 'appeal.assigned', 'appeal.released', 'appeal.escalated', 'appeal.approved', 'appeal.rejected',
        'report.claim', 'report.assign', 'report.release', 'report.priority', 'report.escalate', 'report.resolve',
        'report.dismiss', 'report.reopen', 'report.moderation_action_applied', 'report.moderation_action_reversed',
        'plan.created', 'plan.updated', 'plan.activated', 'plan.deactivated',
        'subscription.created', 'subscription.cancelled', 'subscription.extended',
        'user.warning_issued', 'user.suspended', 'user.suspension_restored', 'user.permanently_banned', 'user.permanent_ban_reversed',
        'settings.updated',
    ];

    private const ACTION_PREFIXES = ['admin', 'user', 'report', 'appeal', 'creator', 'creator_application', 'book', 'product', 'purchase', 'marketplace', 'subscription', 'plan', 'ai', 'notifications', 'category', 'tag', 'tracker', 'entry', 'post', 'comment', 'settings'];

    private const TARGET_TYPES = ['admin', 'user', 'report', 'account_appeal', 'creator_application', 'creator_profile', 'book', 'product', 'purchase', 'subscription', 'plan', 'ai_configuration', 'admin_broadcast', 'tracker', 'entry', 'post', 'comment', 'category', 'tag', 'system_setting'];

    private const EVENT_TYPES = [
        'admin_login_failed', 'admin_password_verified', 'admin_2fa_failed', 'admin_login_success', 'admin_logout',
        'admin_reauth_failed', 'admin_reauth_success', 'admin_reauth_required', 'admin_session_expired',
        'admin_session_invalidated', 'admin_session_revoked', 'admin_other_sessions_revoked', 'admin_sessions_invalidated',
        'admin_2fa_enabled', 'admin_2fa_reset', 'admin_recovery_codes_regenerated', 'admin_recovery_code_used',
        'admin_enrollment_completed', 'admin_invitation_issued', 'admin_profile_updated', 'admin_account_reactivated',
        'admin_account_deactivated', 'admin_security_invalidated', 'admin_permission_denied',
        'user_account_suspended', 'user_account_banned', 'user_account_restriction_removed',
    ];

    private const AUTH_FAILURES = ['admin_login_failed', 'admin_2fa_failed', 'admin_reauth_failed'];

    private function authorized(Request $request, string $permission): void
    {
        Gate::forUser($request->user('admin'))->authorize($permission);
    }

    private function filter(Request $request, string $kind): array
    {
        $this->authorized($request, $kind === 'audit' ? 'audit_logs.view' : 'security_events.view');
        $rules = ['period' => ['sometimes', Rule::in(AnalyticsPeriod::TYPES)], 'granularity' => ['sometimes', Rule::in(['day', 'week', 'month'])],
            'from' => ['required_if:period,custom', 'date_format:Y-m-d'], 'to' => ['required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']];
        if ($kind === 'audit') {
            $rules += ['id' => ['sometimes', 'integer', 'min:1'], 'actor_id' => ['sometimes', 'integer', 'min:1'],
                'category' => ['sometimes', Rule::in(self::ACTION_PREFIXES)], 'target_type' => ['sometimes', Rule::in(self::TARGET_TYPES)],
                'target_id' => ['sometimes', 'integer', 'min:1'], 'request_id' => ['sometimes', 'uuid'],
                'sort_by' => ['sometimes', Rule::in(['id', 'occurred_at'])], 'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])]];
        } else {
            $rules += ['event_type' => ['sometimes', Rule::in(self::EVENT_TYPES)], 'admin_id' => ['sometimes', 'integer', 'min:1'],
                'user_id' => ['sometimes', 'integer', 'min:1']];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)), 422);
        abort_if((isset($data['from']) || isset($data['to'])) && ($data['period'] ?? '') !== 'custom', 422);
        $period = AnalyticsPeriod::resolve($data, CarbonImmutable::now(AnalyticsPeriod::platformTimezone()));
        $table = $kind === 'audit' ? 'audit_logs' : 'security_events';
        $query = AnalyticsQuery::inPeriod(DB::table($table), 'occurred_at', $period);
        foreach (($kind === 'audit' ? ['id', 'actor_id', 'target_type', 'target_id', 'request_id'] : ['event_type', 'admin_id', 'user_id']) as $key) {
            if (isset($data[$key])) {
                $query->where($key, $data[$key]);
            }
        }
        if (isset($data['category'])) {
            $query->where('action', 'like', $data['category'].'.%');
        }

        return [$query, $period];
    }

    private function page(Builder $query, Request $request, callable $project, array $columns, string $sort = 'occurred_at'): array
    {
        $direction = $request->input('sort_direction', 'desc');
        $page = $query->orderBy($request->input('sort_by', $sort), $direction)->orderBy('id', $direction)
            ->paginate((int) $request->input('per_page', 20), $columns);

        return ['items' => $page->getCollection()->map($project)->all(), 'pagination' => [
            'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]];
    }

    private function action(string $value): array
    {
        if (in_array($value, self::ACTIONS, true)) {
            return [$value, explode('.', $value, 2)[0]];
        }

        $prefix = explode('.', $value, 2)[0];
        if (in_array($prefix, self::ACTION_PREFIXES, true)) {
            return ['other', $prefix];
        }

        return ['other', 'other'];
    }

    private function audit(object $row): array
    {
        [$action, $category] = $this->action($row->action);

        return ['id' => (int) $row->id, 'actor_id' => $row->actor_id === null ? null : (int) $row->actor_id,
            'action' => $action, 'category' => $category,
            'target_type' => in_array($row->target_type, self::TARGET_TYPES, true) ? $row->target_type : 'other',
            'target_id' => $row->target_id === null ? null : (int) $row->target_id,
            'request_id' => is_string($row->request_id) && Str::isUuid($row->request_id) ? $row->request_id : null,
            'occurred_at' => $row->occurred_at];
    }

    private function event(object $row): array
    {
        return ['id' => (int) $row->id, 'event_type' => in_array($row->event_type, self::EVENT_TYPES, true) ? $row->event_type : 'other',
            'admin_id' => $row->admin_id === null ? null : (int) $row->admin_id,
            'user_id' => $row->user_id === null ? null : (int) $row->user_id,
            'occurred_at' => $row->occurred_at];
    }

    public function auditList(Request $request): array
    {
        [$query, $period] = $this->filter($request, 'audit');

        return ['period' => $period->metadata()] + $this->page($query, $request, $this->audit(...),
            ['id', 'actor_id', 'action', 'target_type', 'target_id', 'request_id', 'occurred_at']);
    }

    public function auditDetail(Request $request, int $id): array
    {
        $this->authorized($request, 'audit_logs.view');
        abort_if($request->query() !== [], 422);
        $row = DB::table('audit_logs')->select('id', 'actor_id', 'action', 'target_type', 'target_id', 'request_id', 'occurred_at')->find($id);
        abort_unless($row, 404);

        return $this->audit($row);
    }

    public function auditStatistics(Request $request): array
    {
        [$query, $period] = $this->filter($request, 'audit');
        $actions = (clone $query)->select('action')->selectRaw('COUNT(*) AS count')->groupBy('action')->get();
        $categories = [];
        foreach ($actions as $row) {
            $category = $this->action($row->action)[1];
            $categories[$category] = ($categories[$category] ?? 0) + (int) $row->count;
        }

        return ['period' => $period->metadata(), 'total' => (clone $query)->count(), 'categories' => $categories,
            'trend' => AnalyticsQuery::series($query, 'occurred_at', $period)];
    }

    public function eventList(Request $request): array
    {
        [$query, $period] = $this->filter($request, 'event');

        return ['period' => $period->metadata()] + $this->page($query, $request, $this->event(...),
            ['id', 'event_type', 'admin_id', 'user_id', 'occurred_at']);
    }

    public function eventDetail(Request $request, int $id): array
    {
        $this->authorized($request, 'security_events.view');
        abort_if($request->query() !== [], 422);
        $row = DB::table('security_events')->select('id', 'event_type', 'admin_id', 'user_id', 'occurred_at')->find($id);
        abort_unless($row, 404);

        return $this->event($row);
    }

    public function eventStatistics(Request $request): array
    {
        [$query, $period] = $this->filter($request, 'event');
        $types = (clone $query)->select('event_type')->selectRaw('COUNT(*) AS count')->groupBy('event_type')->get();
        $distribution = [];
        foreach ($types as $row) {
            $type = in_array($row->event_type, self::EVENT_TYPES, true) ? $row->event_type : 'other';
            $distribution[$type] = ($distribution[$type] ?? 0) + (int) $row->count;
        }

        return ['period' => $period->metadata(), 'total_recorded' => (clone $query)->count(),
            'recorded_authentication_failures' => (clone $query)->whereIn('event_type', self::AUTH_FAILURES)->count(),
            'administrative_events' => (clone $query)->whereNotNull('admin_id')->count(),
            'account_security_changes' => (clone $query)->whereIn('event_type', ['user_account_suspended', 'user_account_banned', 'user_account_restriction_removed'])->count(),
            'event_distribution' => $distribution, 'trend' => AnalyticsQuery::series($query, 'occurred_at', $period)];
    }

    public function overview(Request $request): array
    {
        $this->authorized($request, 'audit_logs.view');
        $this->authorized($request, 'security_events.view');
        abort_if($request->query() !== [], 422);

        return ['recorded_audit_logs' => DB::table('audit_logs')->count(), 'recorded_security_events' => DB::table('security_events')->count(),
            'recorded_authentication_failures' => DB::table('security_events')->whereIn('event_type', self::AUTH_FAILURES)->count(),
            'interpretation' => 'recorded_events_not_confirmed_attacks'];
    }

    public function settings(Request $request): array
    {
        $this->authorized($request, 'security.settings.manage');
        abort_if($request->query() !== [], 422);

        return ['admin_totp_required' => true, 'csrf_required' => true, 'reauthentication_single_use' => true,
            'session_idle_minutes' => AdminSessionService::IDLE_MINUTES, 'reauthentication_window_seconds' => AdminSessionService::REAUTH_SECONDS,
            'editable_settings' => [], 'retention_policy' => 'not_configured_for_admin_editing'];
    }
}
