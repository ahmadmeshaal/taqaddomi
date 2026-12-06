<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\ModerationAction;
use App\Policies\Admin\AccountAppealPolicy;
use App\Services\Account\AccountAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AppealReadService
{
    public function scope(Admin $actor)
    {
        Gate::forUser($actor)->authorize('appeals.view');
        Gate::forUser($actor)->authorize('moderation.actions.view');
        $query = AccountAppeal::query()->whereHas('moderationAction', fn ($q) => $q->where('target_type', 'user')
            ->whereColumn('target_id', 'account_appeals.user_id'));
        if (! $actor->isSuperAdmin()) {
            $query->whereNull('escalated_at')->where(function ($q) use ($actor) {
                $q->where('assigned_to_admin_id', $actor->id)
                    ->orWhere(fn ($open) => $open->whereNull('assigned_to_admin_id')->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at'))
                    ->orWhere(fn ($closed) => $closed->whereIn('status', ['approved', 'rejected', 'withdrawn'])->where('reviewed_by', $actor->id));
            });
        }

        return $query;
    }

    public function find(Admin $actor, int $id): AccountAppeal
    {
        return $this->scope($actor)->findOrFail($id);
    }

    private function filtered(Request $request, bool $creationPeriod = true)
    {
        $rules = ['search' => ['sometimes', 'regex:/^[1-9][0-9]{0,17}$/D'],
            'status' => ['sometimes', Rule::in(['pending', 'under_review', 'approved', 'rejected', 'withdrawn'])],
            'action_type' => ['sometimes', Rule::in(['suspend_account', 'ban_account', 'warning', 'restrict_distribution'])],
            'scope' => ['sometimes', Rule::in(['unassigned', 'assigned_to_me', 'escalated', 'all_authorized'])],
            'inactive_reviewer' => ['sometimes', 'boolean'],
            'created_from' => ['sometimes', 'date_format:Y-m-d'], 'created_to' => ['sometimes', 'date_format:Y-m-d'],
            'sort_by' => ['sometimes', Rule::in(['id', 'created_at'])], 'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']];
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)), 422);
        abort_if(isset($data['created_from'], $data['created_to']) && $data['created_to'] < $data['created_from'], 422);
        $actor = $request->user('admin');
        $query = $this->scope($actor);
        abort_if((($data['scope'] ?? null) === 'escalated' || $request->boolean('inactive_reviewer')) && ! $actor->isSuperAdmin(), 403);
        if (isset($data['search'])) {
            $query->whereKey($data['search']);
        }
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (isset($data['action_type'])) {
            $query->whereHas('moderationAction', fn ($q) => $q->where('action_type', $data['action_type']));
        }
        if ($request->boolean('inactive_reviewer')) {
            $query->whereHas('assignee', fn ($q) => $q->where('is_active', false));
        }
        match ($data['scope'] ?? null) {
            'unassigned' => $query->whereNull('assigned_to_admin_id'), 'assigned_to_me' => $query->where('assigned_to_admin_id', $actor->id),
            'escalated' => $query->whereNotNull('escalated_at'), default => null,
        };
        if ($creationPeriod) {
            $this->period($query, $request, 'created_at');
        }

        return $query;
    }

    private function period($query, Request $request, string $column): void
    {
        if ($request->filled('created_from')) {
            $query->where($column, '>=', $request->string('created_from').' 00:00:00');
        }
        if ($request->filled('created_to')) {
            $query->where($column, '<', Carbon::parse($request->string('created_to'))->addDay()->toDateTimeString());
        }
    }

    public function listing(Request $request, bool $queue): array
    {
        $query = $this->filtered($request);
        if ($queue) {
            Gate::forUser($request->user('admin'))->authorize('appeals.review');
            $query->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at');
        }
        $query->select(['id', 'user_id', 'moderation_action_id', 'status', 'assigned_to_admin_id', 'escalated_at', 'created_at', 'resolved_at'])
            ->with('moderationAction:id,action_type')->orderBy($request->input('sort_by', 'created_at'), $request->input('sort_direction', $queue ? 'asc' : 'desc'))->orderBy('id');

        return $this->page($query, $request, $this->summary(...));
    }

    public function summary(AccountAppeal $appeal): array
    {
        return ['id' => $appeal->id, 'user_id' => $appeal->user_id, 'moderation_action_id' => $appeal->moderation_action_id,
            'action_type' => $appeal->moderationAction?->action_type, 'status' => $appeal->status,
            'assigned_to_admin_id' => $appeal->assigned_to_admin_id, 'assignment_state' => $appeal->assigned_to_admin_id ? 'assigned' : 'unassigned',
            'escalated' => $appeal->escalated_at !== null, 'created_at' => $appeal->created_at?->toIso8601String(), 'resolved_at' => $appeal->resolved_at?->toIso8601String()];
    }

    public function statistics(Request $request): array
    {
        $query = $this->filtered($request);
        $events = AuditLog::where('target_type', 'account_appeal')->whereIn('target_id', $this->filtered($request, false)->select('id'))
            ->whereIn('action', ['appeal.approved', 'appeal.rejected']);
        $this->period($events, $request, 'occurred_at');
        $seconds = DB::connection()->getDriverName() === 'sqlite' ? "json_extract(after_data, '$.decision_seconds')" : "JSON_UNQUOTE(JSON_EXTRACT(after_data, '$.decision_seconds'))";

        return ['total' => (clone $query)->count(), 'by_status' => (clone $query)->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status'),
            'pending_review' => (clone $query)->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at')->count(),
            'escalated_open' => (clone $query)->whereNotNull('escalated_at')->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at')->count(),
            'decisions_during_period' => (clone $events)->count(), 'average_recorded_decision_seconds' => (clone $events)->avg(DB::raw($seconds))];
    }

    public function details(Request $request, int $id): array
    {
        abort_if($request->query() !== [], 422);

        return DB::transaction(function () use ($request, $id) {
            $actor = app(AdminSessionService::class)->lockCurrentActor($request);
            $reference = $this->find($actor, $id);
            $user = User::query()->lockForUpdate()->findOrFail($reference->user_id);
            $action = ModerationAction::query()->lockForUpdate()->findOrFail($reference->moderation_action_id);
            $appeal = AccountAppeal::query()->lockForUpdate()->findOrFail($id);
            $this->assertAssociation($appeal, $action, $user->id);
            abort_unless($this->scope($actor)->whereKey($id)->exists(), 404);
            $policy = app(AccountAppealPolicy::class);
            $inspected = $policy->review($actor, $appeal);
            $accounts = app(AccountAccess::class);
            $effective = $accounts->effectiveActions()->whereKey($action->id)->exists();
            $decisions = [];
            if ($inspected) {
                if ($policy->resolve($actor, $appeal, $action, false)) {
                    $decisions[] = 'reject';
                }
                if ($effective && ! $accounts->voluntaryStatus($user) && $policy->resolve($actor, $appeal, $action, true)) {
                    $decisions[] = 'approve';
                }
                app(AppealWorkflowService::class)->record($actor->id, $appeal, 'inspected', [], ['moderation_action_id' => $action->id]);
            }

            return $this->summary($appeal) + ['statement' => $inspected ? $appeal->reason : null,
                'account' => ['id' => $user->id, 'effective_status' => $accounts->status($user)],
                'restriction' => ['effective' => $effective, 'starts_at' => $action->starts_at?->toIso8601String(), 'ends_at' => $action->ends_at?->toIso8601String()],
                'available_decisions' => $decisions, 'approval_requires_reauthentication' => $action->action_type === AccountAccess::BAN];
        }, 3);
    }

    public function assertAssociation(AccountAppeal $appeal, ModerationAction $action, int $user): void
    {
        abort_unless((int) $appeal->user_id === $user && (int) $appeal->moderation_action_id === $action->id
            && $action->target_type === 'user' && (int) $action->target_id === $user, 409);
    }

    public function history(Request $request, int $id): array
    {
        $this->find($request->user('admin'), $id);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        abort_if(array_diff(array_keys($request->query()), ['page', 'per_page']), 422);
        $query = AuditLog::where('target_type', 'account_appeal')->where('target_id', $id)->where('action', 'like', 'appeal.%')->orderByDesc('id');

        return $this->page($query, $request, fn ($event) => ['id' => $event->id, 'event' => $event->action, 'actor_id' => $event->actor_id,
            'previous_status' => $event->before_data['status'] ?? null, 'resulting_status' => $event->after_data['status'] ?? null,
            'assigned_to_admin_id' => $event->after_data['assigned_to_admin_id'] ?? null, 'occurred_at' => $event->occurred_at?->toIso8601String()]);
    }

    private function page($query, Request $request, callable $map): array
    {
        $page = $query->paginate($request->integer('per_page', 20));

        return ['items' => $page->getCollection()->map($map)->values()->all(), 'pagination' => [
            'total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage()]];
    }
}
