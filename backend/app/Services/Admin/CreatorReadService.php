<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use App\Policies\Admin\CreatorManagementPolicy;
use App\Services\Creator\CreatorEligibility;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CreatorReadService
{
    private function filtered(Request $request, bool $applications, bool $dates = true)
    {
        Gate::forUser($request->user('admin'))->authorize('creators.view');
        $rules = ['search' => ['sometimes', 'regex:/^[1-9][0-9]{0,17}$/D'], 'expertise' => ['sometimes', 'string', 'max:150'],
            'status' => ['sometimes', Rule::in($applications ? ['pending', 'approved', 'rejected', 'withdrawn'] : ['active', 'suspended', 'revoked'])],
            'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d'],
            'sort_by' => ['sometimes', Rule::in(['id', $applications ? 'created_at' : 'approved_at'])], 'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']];
        $rules[$applications ? 'review_state' : 'eligibility'] = ['sometimes', Rule::in($applications ? ['unassigned', 'assigned_to_me', 'assigned'] : ['eligible', 'ineligible'])];
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)), 422);
        abort_if(isset($data['from'], $data['to']) && $data['to'] < $data['from'], 422);
        $query = $applications ? CreatorApplication::query() : CreatorProfile::query();
        foreach (['expertise', 'status'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        if (isset($data['search'])) {
            $query->whereKey($data['search']);
        }
        if ($applications) {
            match ($data['review_state'] ?? null) {
                'unassigned' => $query->whereNull('assigned_to_admin_id'), 'assigned' => $query->whereNotNull('assigned_to_admin_id'),
                'assigned_to_me' => $query->where('assigned_to_admin_id', $request->user('admin')->id), default => null,
            };
        } elseif (isset($data['eligibility'])) {
            $ids = app(CreatorEligibility::class)->eligibleProfiles()->select('id');
            $data['eligibility'] === 'eligible' ? $query->whereIn('id', $ids) : $query->whereNotIn('id', $ids);
        }
        if ($dates) {
            $this->period($query, $request, $applications ? 'created_at' : 'approved_at');
        }

        return $query;
    }

    private function period($query, Request $request, string $column): void
    {
        if ($request->filled('from')) {
            $query->where($column, '>=', $request->string('from').' 00:00:00');
        }
        if ($request->filled('to')) {
            $query->where($column, '<', Carbon::parse($request->string('to'))->addDay()->toDateTimeString());
        }
    }

    public function listing(Request $request, bool $applications): array
    {
        $query = $this->filtered($request, $applications)->orderBy($request->input('sort_by', $applications ? 'created_at' : 'approved_at'), $request->input('sort_direction', 'desc'))->orderBy('id');
        if ($applications) {
            $query->select(['id', 'user_id', 'expertise', 'status', 'assigned_to_admin_id', 'assigned_at', 'reviewed_at', 'created_at']);
        } else {
            $eligible = app(CreatorEligibility::class)->eligibleProfiles()->select('id');
            $query->select(['id', 'user_id', 'expertise', 'public_author_name', 'status', 'approved_at'])
                ->selectRaw('CASE WHEN id IN ('.$eligible->toSql().') THEN 1 ELSE 0 END AS eligible_marker', $eligible->getBindings());
        }

        return $this->page($query, $request, $applications ? $this->applicationSummary(...) : $this->profileSummary(...));
    }

    public function applicationSummary(CreatorApplication $application): array
    {
        return ['id' => $application->id, 'user_id' => $application->user_id, 'expertise' => $application->expertise,
            'status' => $application->status, 'assigned_to_admin_id' => $application->assigned_to_admin_id,
            'review_state' => $application->status === 'pending' ? ($application->assigned_to_admin_id ? 'under_review' : 'unassigned') : 'closed',
            'created_at' => $application->created_at?->toIso8601String(), 'reviewed_at' => $application->reviewed_at?->toIso8601String()];
    }

    private function profileSummary(CreatorProfile $creator): array
    {
        return ['id' => $creator->id, 'user_id' => $creator->user_id, 'expertise' => $creator->expertise, 'public_author_name' => $creator->public_author_name,
            'status' => $creator->status, 'approved_at' => $creator->approved_at?->toIso8601String(), 'commercially_eligible' => (bool) $creator->eligible_marker];
    }

    public function statistics(Request $request, bool $applications): array
    {
        $query = $this->filtered($request, $applications);
        $result = ['total' => (clone $query)->count(), 'by_status' => (clone $query)->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status')];
        if (! $applications) {
            return $result + ['commercially_eligible' => (clone $query)->whereIn('id', app(CreatorEligibility::class)->eligibleProfiles()->select('id'))->count(),
                'approved_during_period' => (clone $query)->count()];
        }
        $reviewed = $this->filtered($request, true, false)->whereIn('status', ['approved', 'rejected'])->whereNotNull('reviewed_at')
            ->whereColumn('reviewed_at', '>=', 'created_at')->where('reviewed_at', '<=', now());
        $this->period($reviewed, $request, 'reviewed_at');
        $seconds = DB::connection()->getDriverName() === 'sqlite' ? '(julianday(reviewed_at) - julianday(created_at)) * 86400' : 'TIMESTAMPDIFF(SECOND, created_at, reviewed_at)';
        $average = (clone $reviewed)->avg(DB::raw($seconds));

        return $result + ['received_during_period' => (clone $query)->count(),
            'under_review' => (clone $query)->where('status', 'pending')->whereNotNull('assigned_to_admin_id')->count(),
            'decisions_during_period' => (clone $reviewed)->count(), 'average_decision_seconds' => $average === null ? null : (float) $average];
    }

    public function details(Request $request, bool $applications, int $id): array
    {
        abort_if($request->query() !== [], 422);

        return DB::transaction(function () use ($request, $applications, $id) {
            $actor = app(AdminSessionService::class)->lockCurrentActor($request);
            Gate::forUser($actor)->authorize('creators.view');
            $model = $applications ? CreatorApplication::class : CreatorProfile::class;
            $reference = $model::findOrFail($id);
            $user = $reference->user_id ? User::query()->lockForUpdate()->find($reference->user_id) : null;
            $target = $model::query()->lockForUpdate()->findOrFail($id);
            abort_unless($target->user_id === $reference->user_id, 409);
            $eligibility = app(CreatorEligibility::class);
            $eligible = $eligibility->accountEligible($user);
            if (! $applications) {
                $target->eligible_marker = $eligibility->permits($target->setRelation('user', $user));

                return $this->profileSummary($target) + ['account_eligible' => $eligible];
            }
            $policy = app(CreatorManagementPolicy::class);
            $inspect = $policy->inspect($actor, $target);
            if ($inspect) {
                app(CreatorManagementService::class)->record($actor->id, 'creator_application', $id, 'evidence_inspected', [], ['application_id' => $id]);
            }
            $decisions = [];
            if ($target->status === 'pending' && $policy->resolve($actor, $target)) {
                $decisions[] = 'reject';
                if ($eligible && ! CreatorProfile::where('user_id', $target->user_id)->exists() && trim($target->expertise) !== '' && trim($target->experience) !== '') {
                    $decisions[] = 'approve';
                }
            }

            return $this->applicationSummary($target) + ['account_eligible' => $eligible, 'experience' => $inspect ? $target->experience : null,
                'evidence_available' => $inspect ? $target->evidence !== null : null, 'available_decisions' => $decisions];
        }, 3);
    }

    public function history(Request $request, bool $applications, int $id): array
    {
        Gate::forUser($request->user('admin'))->authorize('creators.view');
        ($applications ? CreatorApplication::class : CreatorProfile::class)::findOrFail($id);
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        abort_if(array_diff(array_keys($request->query()), ['per_page', 'page']), 422);
        $query = AuditLog::where('target_type', $applications ? 'creator_application' : 'creator_profile')->where('target_id', $id)->orderByDesc('id');

        return $this->page($query, $request, fn ($event) => ['id' => $event->id, 'event' => $event->action, 'actor_id' => $event->actor_id,
            'previous_status' => $event->before_data['status'] ?? null, 'status' => $event->after_data['status'] ?? null,
            'occurred_at' => $event->occurred_at?->toIso8601String()]);
    }

    public function activity(Request $request, int $id): array
    {
        Gate::forUser($request->user('admin'))->authorize('creators.view');
        abort_if($request->query() !== [], 422);
        CreatorProfile::findOrFail($id);
        $books = DB::table('books')->where('creator_profile_id', $id);
        $products = DB::table('products')->where('creator_profile_id', $id);
        $versions = DB::table('product_versions')->whereIn('product_id', (clone $products)->select('id'));
        $purchases = DB::table('purchases')->whereIn('product_version_id', (clone $versions)->select('id'))->where('is_demo', true);

        return ['books' => (clone $books)->count(), 'book_states' => (clone $books)->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status'),
            'products' => (clone $products)->count(), 'published_products' => (clone $products)->where('status', 'published')->count(),
            'versions' => (clone $versions)->count(), 'approved_versions' => (clone $versions)->where('status', 'approved')->count(),
            'demo_commerce' => ['is_simulated' => true, 'retained_purchases' => (clone $purchases)->count(),
                'completed_available_purchases' => (clone $purchases)->where('status', 'completed')->whereNull('revoked_at')->count()],
            'real_revenue' => null, 'payouts' => null];
    }

    private function page($query, Request $request, callable $map): array
    {
        $page = $query->paginate($request->integer('per_page', 20));

        return ['items' => $page->getCollection()->map($map)->values()->all(), 'pagination' => [
            'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]];
    }
}
