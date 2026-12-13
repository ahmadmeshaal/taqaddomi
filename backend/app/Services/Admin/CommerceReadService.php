<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Subscription;
use App\Services\Commerce\PlanConfiguration;
use App\Services\Commerce\SubscriptionEntitlements;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CommerceReadService
{
    private function authorize(Request $request, string $kind): void
    {
        Gate::forUser($request->user('admin'))->authorize($kind === 'plan' ? 'plans.view' : 'subscriptions.view');
    }

    private function filtered(Request $request, string $kind, bool $dates = true)
    {
        $this->authorize($request, $kind);
        $rules = ['search' => ['sometimes', 'regex:/^[1-9][0-9]{0,17}$/D'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'sort_by' => ['sometimes', Rule::in($kind === 'plan' ? ['id', 'created_at', 'name', 'price'] : ['id', 'created_at', 'starts_at', 'ends_at'])],
            'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d']];
        if ($kind === 'plan') {
            $rules += ['slug' => ['sometimes', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'], 'is_active' => ['sometimes', 'boolean']];
        } else {
            $rules += ['plan_slug' => ['sometimes', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'], 'status' => ['sometimes', Rule::in(['active', 'expired', 'cancelled'])],
                'user_id' => ['sometimes', 'integer', 'min:1'], 'is_demo' => ['sometimes', 'boolean'],
                'expires_from' => ['sometimes', 'date_format:Y-m-d'], 'expires_to' => ['sometimes', 'date_format:Y-m-d'],
                'temporal_status' => ['sometimes', Rule::in(['current', 'expired', 'cancelled', 'scheduled'])]];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)), 422);
        $query = ($kind === 'plan' ? Plan::class : Subscription::class)::query();
        foreach (['status', 'slug', 'is_active', 'user_id', 'is_demo'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        if (isset($data['search'])) {
            $query->whereKey($data['search']);
        }
        if (isset($data['plan_slug'])) {
            $query->whereHas('plan', fn ($q) => $q->where('slug', $data['plan_slug']));
        }
        if (isset($data['temporal_status'])) {
            $query->whereRaw('('.$this->temporalCase().') = ?', [now(), now(), now(), $data['temporal_status']]);
        }
        foreach ([['from', 'to', 'created_at'], ['expires_from', 'expires_to', 'ends_at']] as [$from, $to, $column]) {
            abort_if(isset($data[$from], $data[$to]) && $data[$to] < $data[$from], 422);
            if ($dates || $column === 'ends_at') {
                if (isset($data[$from])) {
                    $query->where($column, '>=', $data[$from].' 00:00:00');
                }
                if (isset($data[$to])) {
                    $query->where($column, '<', Carbon::parse($data[$to])->addDay()->toDateTimeString());
                }
            }
        }

        return $query;
    }

    public function listing(Request $request, string $kind): array
    {
        $query = $this->filtered($request, $kind)->orderBy($request->input('sort_by', 'id'), $request->input('sort_direction', 'desc'))->orderBy('id');
        if ($kind === 'subscription') {
            $this->withEligibility($query);
        }

        return $this->page($query, $request, fn ($row) => $this->projection($row, $kind));
    }

    private function withEligibility($query): void
    {
        $resolver = app(SubscriptionEntitlements::class);
        $candidates = $resolver->candidates()->select('id');
        $query->select('subscriptions.*')->selectRaw('CASE WHEN ? = 1 AND id IN ('.$candidates->toSql().') THEN 1 ELSE 0 END AS eligibility_candidate', [$resolver->fallback() ? 1 : 0, ...$candidates->getBindings()])
            ->with('plan:id,slug');
    }

    private function projection($row, string $kind): array
    {
        $service = app(CommerceManagementService::class);
        if ($kind === 'plan') {
            return $service->planData($row);
        }

        return $service->subscriptionData($row) + ['temporal_status' => $row->status === 'cancelled' || $row->cancelled_at?->lte(now()) ? 'cancelled'
            : ($row->status === 'expired' || $row->ends_at?->lte(now()) ? 'expired' : ($row->starts_at->gt(now()) ? 'scheduled' : 'current')),
            'effective_entitlement' => (bool) $row->eligibility_candidate && app(PlanConfiguration::class)->validSnapshot($row)];
    }

    public function details(Request $request, string $kind, int $id): array
    {
        $this->authorize($request, $kind);
        abort_if($request->query() !== [], 422);
        $query = ($kind === 'plan' ? Plan::class : Subscription::class)::query();
        if ($kind === 'subscription') {
            $this->withEligibility($query);
        }

        return $this->projection($query->findOrFail($id), $kind);
    }

    public function user(Request $request, int $id): array
    {
        $this->authorize($request, 'subscription');
        Gate::forUser($request->user('admin'))->authorize('users.view');
        abort_if($request->query() !== [], 422);

        return app(SubscriptionEntitlements::class)->resolve(User::findOrFail($id));
    }

    public function statistics(Request $request, string $kind): array
    {
        $query = $this->filtered($request, $kind);
        $resolver = app(SubscriptionEntitlements::class);
        if ($kind === 'plan') {
            $distribution = $resolver->distribution(Subscription::whereIn('plan_id', (clone $query)->select('id')));
            $fallback = $resolver->fallback();
            $free = $fallback && (clone $query)->whereKey($fallback->id)->exists()
                ? max(0, $resolver->eligibleUsers()->count() - $resolver->distribution()['unique_effective_users']) : ($fallback ? 0 : null);

            return ['total' => (clone $query)->count(), 'active' => (clone $query)->where('is_active', true)->count(),
                'inactive' => (clone $query)->where('is_active', false)->count(), 'fallback_available' => $fallback !== null,
                'free_fallback_users' => $free, 'fallback_population' => 'verified_adult_eligible_accounts', 'effective_paid_distribution' => $distribution];
        }

        return ['total' => (clone $query)->count(), 'total_retained' => $this->filtered($request, $kind, false)->count(),
            'by_stored_status' => (clone $query)->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status'),
            'by_temporal_status' => (clone $query)->selectRaw($this->temporalCase().' AS temporal_state, COUNT(*) AS aggregate', [now(), now(), now()])->groupBy('temporal_state')->pluck('aggregate', 'temporal_state'),
            'effective' => $resolver->distribution(clone $query), 'unique_subscribed_users' => (clone $query)->distinct()->count('user_id'),
            'demo_records' => (clone $query)->where('is_demo', true)->count(),
            'expiring_next_7_days' => (clone $query)->effectiveAt(now())->whereNotNull('ends_at')->where('ends_at', '<=', now()->addDays(7))->count(),
            'real_recurring_revenue' => ['available' => false, 'reason' => 'REAL_PAYMENTS_NOT_IMPLEMENTED']];
    }

    private function temporalCase(): string
    {
        return "CASE WHEN status = 'cancelled' OR cancelled_at <= ? THEN 'cancelled' WHEN status = 'expired' OR ends_at <= ? THEN 'expired' WHEN starts_at > ? THEN 'scheduled' ELSE 'current' END";
    }

    public function history(Request $request, int $id): array
    {
        $this->authorize($request, 'subscription');
        Subscription::findOrFail($id);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        abort_if(array_diff(array_keys($request->query()), ['page', 'per_page']), 422);
        $query = AuditLog::where('target_type', 'subscription')->where('target_id', $id)->orderByDesc('id');

        return $this->page($query, $request, fn ($row) => ['id' => $row->id, 'event' => $row->action, 'actor_id' => $row->actor_id,
            'before' => array_intersect_key($row->before_data ?? [], array_flip(['status', 'starts_at', 'ends_at', 'cancelled_at'])),
            'after' => array_intersect_key($row->after_data ?? [], array_flip(['status', 'starts_at', 'ends_at', 'cancelled_at'])),
            'occurred_at' => $row->occurred_at?->toIso8601String()]);
    }

    private function page($query, Request $request, callable $map): array
    {
        $page = $query->paginate($request->integer('per_page', 20));

        return ['items' => $page->getCollection()->map($map)->values()->all(), 'pagination' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]];
    }
}
