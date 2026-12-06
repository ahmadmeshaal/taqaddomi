<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Policies\Admin\ReportPolicy;
use App\Services\Account\AccountAccess;
use App\Services\Admin\AdminSessionService;
use App\Services\Admin\ModerationContentAccess;
use App\Services\Admin\ReportAccess;
use App\Services\Admin\ReportModerationDispatcher;
use App\Services\Admin\ReportTargetLocks;
use App\Services\Admin\ReportWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReportManagementController extends Controller
{
    public function index(Request $request)
    {
        $query = $this->reports($request);
        if ($request->route('operation') === 'queue') {
            Gate::authorize('reports.review');
            $query->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at');
        }
        $query->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
            ->orderBy('created_at')->orderBy('id')->select(['id', 'reportable_type', 'status', 'priority', 'assigned_to_admin_id', 'escalated_at', 'created_at']);

        return $this->ok($this->page($query, $request, fn ($report) => app(ReportAccess::class)->summary($report)));
    }

    private function reports(Request $request, bool $creationPeriod = true)
    {
        $rules = ['status' => ['sometimes', Rule::in(['pending', 'under_review', 'resolved', 'dismissed'])],
            'priority' => ['sometimes', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'target_type' => ['sometimes', Rule::in(ReportAccess::TARGETS)],
            'search' => ['sometimes', 'regex:/^[1-9][0-9]{0,17}$/D'], 'reason' => ['sometimes', 'string', 'max:50'],
            'scope' => ['sometimes', Rule::in(['unassigned', 'assigned_to_me', 'escalated', 'all_authorized'])],
            'inactive_reviewer' => ['sometimes', 'boolean'],
            'created_from' => ['sometimes', 'date_format:Y-m-d'], 'created_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:created_from'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']];
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)), 422);
        $actor = $request->user('admin');
        abort_if(($data['scope'] ?? null) === 'escalated' && ! $actor->isSuperAdmin(), 403);
        $query = app(ReportAccess::class)->scope(Report::query(), $actor);
        if ($request->boolean('inactive_reviewer')) {
            abort_unless($actor->isSuperAdmin(), 403);
            $query->whereHas('assignee', fn ($admin) => $admin->where('is_active', false));
        }
        foreach (['status', 'priority', 'reason'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        if (isset($data['target_type'])) {
            $query->where('reportable_type', $data['target_type']);
        }
        if (isset($data['search'])) {
            $query->whereKey($data['search']);
        }
        if ($creationPeriod && isset($data['created_from'])) {
            $query->where('created_at', '>=', $data['created_from'].' 00:00:00');
        }
        if ($creationPeriod && isset($data['created_to'])) {
            $query->where('created_at', '<', Carbon::parse($data['created_to'])->addDay()->toDateTimeString());
        }
        match ($data['scope'] ?? null) {
            'unassigned' => $query->whereNull('assigned_to_admin_id'),
            'assigned_to_me' => $query->where('assigned_to_admin_id', $actor->id),
            'escalated' => $query->whereNotNull('escalated_at'), default => null,
        };

        return $query;
    }

    public function statistics(Request $request)
    {
        $query = $this->reports($request);
        $statuses = (clone $query)->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $priorities = (clone $query)->selectRaw('priority, COUNT(*) AS aggregate')->groupBy('priority')->pluck('aggregate', 'priority');
        // Durable closure events keep earlier decisions measurable after a reopen.
        $history = AuditLog::where('target_type', 'report')->whereIn('target_id', $this->reports($request, false)->select('id'))
            ->whereIn('action', ['report.resolve', 'report.dismiss']);
        $periodClosures = clone $history;
        if ($request->filled('created_from')) {
            $periodClosures->where('occurred_at', '>=', $request->string('created_from').' 00:00:00');
        }
        if ($request->filled('created_to')) {
            $periodClosures->where('occurred_at', '<', Carbon::parse($request->string('created_to'))->addDay()->toDateTimeString());
        }
        $driver = DB::connection()->getDriverName();
        $seconds = $driver === 'sqlite' ? "json_extract(after_data, '$.resolution_seconds')" : "JSON_UNQUOTE(JSON_EXTRACT(after_data, '$.resolution_seconds'))";

        return $this->ok(['total' => (clone $query)->count(), 'by_status' => $statuses, 'by_priority' => $priorities,
            'unassigned' => (clone $query)->whereNull('assigned_to_admin_id')->whereIn('status', ['pending', 'under_review'])->count(),
            'assigned_open' => (clone $query)->whereNotNull('assigned_to_admin_id')->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at')->count(),
            'urgent_open' => (clone $query)->where('priority', 'urgent')->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at')->count(),
            'by_target_type' => (clone $query)->selectRaw('reportable_type, COUNT(*) AS aggregate')->groupBy('reportable_type')->pluck('aggregate', 'reportable_type'),
            'received_during_period' => (clone $query)->count(), 'closed_during_period' => (clone $periodClosures)->count(),
            'escalated_open' => (clone $query)->whereNotNull('escalated_at')->whereIn('status', ['pending', 'under_review'])->count(),
            'recorded_closures' => (clone $history)->count(), 'average_recorded_resolution_seconds' => (clone $periodClosures)->avg(DB::raw($seconds))]);
    }

    public function show(Request $request, int $report)
    {
        $case = Report::findOrFail($report);
        $access = app(ReportAccess::class);
        $access->view($request->user('admin'), $case);
        $actor = $request->user('admin');
        $current = app(ReportPolicy::class)->reviewCase($actor, $case);
        $actions = [];
        if ($current) {
            $actions = ['release', 'priority', 'escalate', 'evidence'];
            foreach (['resolve', 'dismiss'] as $operation) {
                if (Gate::forUser($actor)->allows('reports.'.$operation)) {
                    $actions[] = $operation;
                }
            }
            $actions = array_merge($actions, $access->domainActions($actor, $case));
        }
        if ($case->status === 'pending' && $case->assigned_to_admin_id === null && $access->eligible($actor, $case->reportable_type)
            && ($case->escalated_at === null || $actor->isSuperAdmin())) {
            $actions[] = 'claim';
        }
        if ($actor->isSuperAdmin() && Gate::forUser($actor)->allows('reports.review')) {
            $actions[] = in_array($case->status, ['resolved', 'dismissed'], true) ? 'reopen' : 'assign';
        }

        return $this->ok($access->summary($case) + ['target_id' => $case->reportable_id, 'reason' => $case->reason,
            'resolved_at' => $case->resolved_at?->toIso8601String(), 'evidence_access' => $current, 'available_actions' => $actions]);
    }

    public function evidence(Request $request, int $report)
    {
        abort_if($request->query() !== [], 422);

        return DB::transaction(function () use ($request, $report) {
            $actor = app(AdminSessionService::class)->lockCurrentActor($request);
            $reference = Report::findOrFail($report);
            $access = app(ReportAccess::class);
            $access->view($actor, $reference);
            $target = app(ReportTargetLocks::class)->lock($reference->reportable_type, $reference->reportable_id);
            $case = Report::query()->lockForUpdate()->findOrFail($report);
            abort_unless($reference->reportable_type === $case->reportable_type && $reference->reportable_id === $case->reportable_id, 409);
            $access->reviewer($actor, $case);
            Gate::forUser($actor)->authorize($access->targetPermission($case->reportable_type));
            $content = null;
            if (in_array($case->reportable_type, ['tracker', 'entry', 'post', 'comment'], true)) {
                $domain = clone $request;
                $domain->merge(['report_id' => $case->id]);
                if (app(ModerationContentAccess::class)->level($domain, $target) === 'report_scoped_content') {
                    // Social lock projections intentionally omit bodies; reload only this exact target after authorization.
                    $target->refresh();
                    $content = match ($case->reportable_type) {
                        'tracker' => ['title' => $target->title, 'description' => $target->description],
                        'entry' => ['title' => $target->title, 'content' => $target->content], default => ['content' => $target->content],
                    };
                }
            }
            app(ReportWorkflowService::class)->record($actor->id, $case->id, 'evidence_inspected', [], ['target_type' => $case->reportable_type, 'target_id' => $case->reportable_id]);

            return $this->ok(['report_id' => $case->id, 'target_type' => $case->reportable_type, 'target_id' => $case->reportable_id,
                'content' => $content, 'stored_evidence_available' => $case->evidence !== null,
                'access' => $content === null ? 'metadata_only' : 'exact_target_content']);
        }, 3);
    }

    public function history(Request $request, int $report)
    {
        $case = Report::findOrFail($report);
        app(ReportAccess::class)->view($request->user('admin'), $case);
        $actor = $request->user('admin');
        $decisionAccess = $actor->isSuperAdmin() || (int) $case->assigned_to_admin_id === $actor->id || (int) $case->reviewed_by === $actor->id;
        $query = AuditLog::where('target_type', 'report')->where('target_id', $report)->where('action', 'like', 'report.%')->orderByDesc('id');

        return $this->ok($this->page($query, $request, fn ($event) => ['id' => $event->id, 'event' => $event->action,
            'actor_id' => $event->actor_id, 'occurred_at' => $event->occurred_at?->toIso8601String(),
            'previous_status' => $event->before_data['status'] ?? null, 'resulting_status' => $event->after_data['status'] ?? null,
            'previous_priority' => $event->before_data['priority'] ?? null, 'resulting_priority' => $event->after_data['priority'] ?? null,
            'assigned_to_admin_id' => $event->after_data['assigned_to_admin_id'] ?? null,
            'moderation_action_id' => $event->after_data['moderation_action_id'] ?? null,
            'reason' => $decisionAccess ? $event->reason : null]));
    }

    public function reportActions(Request $request, int $report)
    {
        $case = Report::findOrFail($report);
        app(ReportAccess::class)->view($request->user('admin'), $case);

        return $this->ok($this->page($this->actionsQuery($request)->where('report_id', $report)->orderByDesc('id'), $request, $this->actionSummary(...)));
    }

    public function workflow(Request $request, int $report)
    {
        return $this->ok(app(ReportWorkflowService::class)->apply($request, $report, $request->route('operation')));
    }

    public function applyAction(Request $request, int $report)
    {
        $result = app(ReportModerationDispatcher::class)->apply($request, $report);

        return $this->ok($result)->setStatusCode($result['created'] ? 201 : 200);
    }

    private function actionsQuery(Request $request, bool $creationPeriod = true)
    {
        $rules = ['target_type' => ['sometimes', Rule::in(['user', 'tracker', 'entry', 'post', 'comment'])],
            'action_type' => ['sometimes', Rule::in(['warning', 'suspend_account', 'ban_account', 'restrict_distribution'])],
            'status' => ['sometimes', Rule::in(['active', 'expired', 'revoked'])],
            'issuer_role' => ['sometimes', Rule::in(['admin', 'super_admin'])], 'report_id' => ['sometimes', 'integer', 'min:1'],
            'created_from' => ['sometimes', 'date_format:Y-m-d'], 'created_to' => ['sometimes', 'date_format:Y-m-d'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']];
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)), 422);
        abort_if(isset($data['created_from'], $data['created_to']) && $data['created_to'] < $data['created_from'], 422);
        $actor = $request->user('admin');
        Gate::forUser($actor)->authorize('moderation.actions.view');
        $types = array_values(array_filter(['user', 'tracker', 'entry', 'post', 'comment'],
            fn ($type) => Gate::forUser($actor)->allows(app(ReportAccess::class)->targetPermission($type))));

        $query = ModerationAction::whereIn('target_type', $types)->where(fn ($q) => $q->whereNull('report_id')
            ->orWhereIn('report_id', app(ReportAccess::class)->scope(Report::query(), $actor)->select('id')));
        foreach (['target_type', 'action_type', 'status', 'issuer_role', 'report_id'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        if ($creationPeriod && isset($data['created_from'])) {
            $query->where('created_at', '>=', $data['created_from'].' 00:00:00');
        }
        if ($creationPeriod && isset($data['created_to'])) {
            $query->where('created_at', '<', Carbon::parse($data['created_to'])->addDay()->toDateTimeString());
        }

        return $query;
    }

    public function actions(Request $request)
    {
        return $this->ok($this->page($this->actionsQuery($request)->orderByDesc('id'), $request, $this->actionSummary(...)));
    }

    public function actionStatistics(Request $request)
    {
        $query = $this->actionsQuery($request);
        $reversed = $this->actionsQuery($request, false)->whereNotNull('revoked_at');
        if ($request->filled('created_from')) {
            $reversed->where('revoked_at', '>=', $request->string('created_from').' 00:00:00');
        }
        if ($request->filled('created_to')) {
            $reversed->where('revoked_at', '<', Carbon::parse($request->string('created_to'))->addDay()->toDateTimeString());
        }

        return $this->ok(['total' => (clone $query)->count(), 'effective_restrictions' => (clone $query)->whereNull('revoked_at')->effectiveAt(now())->count(),
            'applied_during_period' => (clone $query)->count(), 'reversed_during_period' => $reversed->count(),
            'warnings' => (clone $query)->where('action_type', 'warning')->count(), 'revoked' => (clone $query)->whereNotNull('revoked_at')->count(),
            'expired' => (clone $query)->whereNull('revoked_at')->where('ends_at', '<=', now())->count(),
            'temporary_suspensions' => (clone $query)->where('action_type', 'suspend_account')->count(),
            'permanent_bans' => (clone $query)->where('action_type', 'ban_account')->count(),
            'content_restrictions' => (clone $query)->where('action_type', 'restrict_distribution')->count(),
            'by_target_type' => (clone $query)->selectRaw('target_type, COUNT(*) AS aggregate')->groupBy('target_type')->pluck('aggregate', 'target_type'),
            'distinct_effective_targets' => DB::query()->fromSub((clone $query)->whereNull('revoked_at')->effectiveAt(now())->select('target_type', 'target_id')->distinct(), 'effective_targets')->count()]);
    }

    public function action(Request $request, int $action)
    {
        $record = $this->actionsQuery($request)->findOrFail($action);
        $summary = $this->actionSummary($record);
        $actor = $request->user('admin');
        $permanent = $record->action_type === 'ban_account' || ($record->target_type !== 'user' && $record->issuer_role === 'super_admin');
        $permission = $permanent ? 'moderation.actions.reverse_permanent' : 'moderation.actions.reverse_temporary';
        $eligible = $summary['effective'] && Gate::forUser($actor)->allows($permission)
            && ($record->issuer_role === 'admin' || ($record->issuer_role === 'super_admin' && $actor->isSuperAdmin()));
        $context = null;
        if ($eligible && $record->target_type === 'user') {
            $user = User::find($record->target_id);
            $eligible = $user && ! app(AccountAccess::class)->voluntaryStatus($user)
                && Gate::forUser($actor)->allows('moderate', [$user, $permanent ? 'unban' : 'restore', $record]);
        } elseif ($eligible) {
            $model = match ($record->target_type) {
                'tracker' => Tracker::class, 'entry' => Entry::class,
                'post' => Post::class, 'comment' => Comment::class, default => null,
            };
            $target = $model ? $model::find($record->target_id) : null;
            $case = $record->report_id ? Report::find($record->report_id) : null;
            $caseAccess = $case && app(ReportPolicy::class)->reviewCase($actor, $case)
                && $case->reportable_type === $record->target_type && (int) $case->reportable_id === (int) $record->target_id;
            $eligible = $target && Gate::forUser($actor)->allows(app(ReportAccess::class)->targetPermission($record->target_type))
                && (app(ModerationContentAccess::class)->publicVisibility($target) || $caseAccess);
            $context = $caseAccess ? $case->id : null;
        }
        $proof = ! $permanent || app(AdminSessionService::class)->hasRecentReauthentication($request);

        return $this->ok($summary + ['available_actions' => $eligible && $proof ? ['reverse'] : [],
            'reversal' => ['requires_reauthentication' => $permanent, 'report_context_id' => $context]]);
    }

    public function reverse(Request $request, int $action)
    {
        $this->actionsQuery($request)->findOrFail($action);

        return $this->ok(app(ReportModerationDispatcher::class)->reverse($request, $action));
    }

    private function actionSummary(ModerationAction $action): array
    {
        $effective = $action->action_type !== 'warning' && $action->status === 'active' && $action->revoked_at === null
            && ($action->starts_at === null || $action->starts_at->lte(now())) && ($action->ends_at === null || $action->ends_at->gt(now()));

        return ['id' => $action->id, 'report_id' => $action->report_id, 'target_type' => $action->target_type,
            'target_id' => $action->target_id, 'action_type' => $action->action_type, 'status' => $action->status,
            'effective' => $effective, 'direct' => true, 'issuer_role' => $action->issuer_role,
            'starts_at' => $action->starts_at?->toIso8601String(), 'ends_at' => $action->ends_at?->toIso8601String(),
            'revoked_at' => $action->revoked_at?->toIso8601String()];
    }

    private function page($query, Request $request, callable $map): array
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        $page = $query->paginate($request->integer('per_page', 20));

        return ['items' => $page->getCollection()->map($map)->values()->all(),
            'pagination' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]];
    }

    private function ok(array $data)
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
