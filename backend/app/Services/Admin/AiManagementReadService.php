<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\AI\AiUsageLog;
use App\Services\Admin\Dashboard\AnalyticsPeriod;
use App\Services\Admin\Dashboard\AnalyticsQuery;
use App\Services\AI\AiConfiguration;
use App\Services\AI\AiQuotaResolver;
use App\Services\AI\AiUsageMetrics;
use App\Services\AI\AiUsageProjection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AiManagementReadService
{
    private const COLUMNS = ['id', 'feature_type', 'provider', 'model', 'input_tokens', 'output_tokens', 'status', 'estimated_cost', 'cost_currency', 'duration_ms', 'error_code', 'created_at'];

    public function read(Request $request, string $operation, ?int $id = null, ?string $feature = null): array
    {
        $permission = match ($operation) {
            'settings' => 'ai.settings.manage', 'usage', 'show', 'user' => 'ai.usage.view', default => 'ai.analytics.view',
        };
        Gate::forUser($request->user('admin'))->authorize($permission);
        $configuration = app(AiConfiguration::class);
        if (in_array($operation, ['features', 'feature', 'settings', 'providers', 'show'], true)) {
            abort_if($request->query() !== [], 422);
            $state = $configuration->read();

            return match ($operation) {
                'features' => ['revision' => $state['revision'], 'features' => $state['features'], 'unavailable_capabilities' => $configuration->unavailableCapabilities()],
                'feature' => $this->feature($feature, $state), 'settings' => $state,
                'providers' => ['providers' => $configuration->providers(), 'selected_provider' => $state['settings']['provider'], 'selected_model' => $state['settings']['model']],
                'show' => app(AiUsageProjection::class)->record(AiUsageLog::select(self::COLUMNS)->findOrFail($id)),
            };
        }
        if ($operation === 'user') {
            Gate::forUser($request->user('admin'))->authorize('users.view');
            $user = User::findOrFail($id);
        }
        [$query, $period] = $this->filtered($request);
        if ($operation === 'user') {
            $query->where('user_id', $user->id);
        }
        if ($operation === 'usage') {
            return ['period' => $period->metadata()] + $this->page($query, $request);
        }
        $projection = app(AiUsageProjection::class);
        if ($operation === 'errors') {
            return ['period' => $period->metadata(), 'categories' => $projection->distribution((clone $query)->whereRaw($projection->column('status').' = ?', ['failed']), 'error_category')];
        }
        $metrics = app(AiUsageMetrics::class)->summarize(clone $query);
        if ($operation === 'user') {
            return ['user_id' => $user->id, 'period' => $period->metadata(), 'summary' => $metrics,
                'quota_resolution' => app(AiQuotaResolver::class)->all($user)] + $this->page($query, $request);
        }
        $result = ['period' => $period->metadata(), 'summary' => $metrics,
            'feature_distribution' => $projection->distribution($query, 'feature'), 'provider_distribution' => $projection->distribution($query, 'provider'),
            'model_distribution' => $projection->distribution($query, 'model'), 'error_categories' => $projection->distribution((clone $query)->whereRaw($projection->column('status').' = ?', ['failed']), 'error_category')];
        if ($operation === 'statistics') {
            $result['request_series'] = AnalyticsQuery::series((clone $query)->toBase(), 'created_at', $period);
        }

        return $result;
    }

    private function feature(string $feature, array $state): array
    {
        app(AiConfiguration::class)->featureKey($feature);

        return ['revision' => $state['revision'], 'feature' => $feature] + $state['features'][$feature];
    }

    private function filtered(Request $request): array
    {
        $rules = ['period' => ['sometimes', Rule::in(AnalyticsPeriod::TYPES)], 'granularity' => ['sometimes', Rule::in(['day', 'week', 'month'])],
            'from' => ['required_if:period,custom', 'date_format:Y-m-d'], 'to' => ['required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['sometimes', 'regex:/^[1-9][0-9]{0,17}$/D'], 'feature' => ['sometimes', Rule::in([...array_keys(AiConfiguration::FEATURES), 'other'])],
            'provider' => ['sometimes', Rule::in(['gemini', 'synthetic', 'other'])], 'model' => ['sometimes', Rule::in(['fixture-only', 'other', ...app(AiConfiguration::class)->models()])],
            'status' => ['sometimes', Rule::in(['pending', 'processing', 'completed', 'failed', 'other'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sort_by' => ['sometimes', Rule::in(['id', 'created_at', 'duration_ms'])], 'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])]];
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)), 422);
        abort_if((isset($data['from']) || isset($data['to'])) && ($data['period'] ?? '') !== 'custom', 422);
        $period = AnalyticsPeriod::resolve($data, CarbonImmutable::now(AnalyticsPeriod::platformTimezone()));
        $query = AiUsageLog::query()->where('created_at', '>=', $period->start->utc())->where('created_at', '<', $period->end->utc());
        if (isset($data['search'])) {
            $query->whereKey($data['search']);
        }
        foreach (['feature', 'provider', 'model', 'status'] as $field) {
            if (isset($data[$field])) {
                [$sql, $bindings] = app(AiUsageProjection::class)->expression($field);
                $query->whereRaw('('.$sql.') = ?', [...$bindings, $data[$field]]);
            }
        }

        return [$query, $period];
    }

    private function page($query, Request $request): array
    {
        $page = $query->select(self::COLUMNS)->orderBy($request->input('sort_by', 'id'), $request->input('sort_direction', 'desc'))->orderBy('id')->paginate($request->integer('per_page', 20));

        return ['items' => $page->getCollection()->map(fn ($row) => app(AiUsageProjection::class)->record($row))->values()->all(),
            'pagination' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]];
    }
}
