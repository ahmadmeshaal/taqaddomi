<?php

namespace App\Services\AI;

use App\Models\AI\AiUsageLog;
use Illuminate\Support\Facades\DB;

class AiUsageProjection
{
    public const ERRORS = ['timeout' => ['demo_timeout', 'timeout', 'request_timeout', 'provider_timeout'],
        'rate_limit' => ['rate_limited', 'rate_limit', 'http_429'], 'provider_authentication' => ['invalid_api_key', 'authentication_failed', 'provider_authentication'],
        'provider_unavailable' => ['provider_error', 'provider_unavailable', 'http_5xx'], 'invalid_response' => ['invalid_response', 'response_invalid'],
        'content_rejected' => ['content_blocked', 'safety_filter'], 'network' => ['network_error', 'connection_error']];

    /** Safe grouping expressions and bindings; raw stored identifiers are never returned. */
    public function expression(string $field): array
    {
        $allowed = match ($field) {
            'feature' => ['progress_analysis', 'writing_assistant', 'weekly_recap', 'monthly_recap'],
            'provider' => ['gemini', 'synthetic'], 'status' => ['pending', 'processing', 'completed', 'failed'],
            default => [],
        };
        if ($field === 'model') {
            $models = app(AiConfiguration::class)->models();
            $provider = $this->column('provider');
            $model = $this->column('model');
            $sql = "CASE WHEN model IS NULL THEN NULL WHEN $provider = 'synthetic' AND $model = 'fixture-only' THEN 'fixture-only'";
            $bindings = [];
            foreach ($models as $identifier) {
                $sql .= " WHEN $provider = 'gemini' AND $model = ? THEN ?";
                $bindings = [...$bindings, $identifier, $identifier];
            }

            return [$sql." ELSE 'other' END", $bindings];
        }
        if ($field === 'error_category') {
            $sql = 'CASE';
            $bindings = [];
            foreach (self::ERRORS as $category => $codes) {
                $sql .= ' WHEN '.$this->column('error_code').' IN ('.implode(',', array_fill(0, count($codes), '?')).') THEN ?';
                $bindings = [...$bindings, ...$codes, $category];
            }

            return [$sql.' WHEN error_code IS NULL AND '.$this->column('status')." = 'failed' THEN 'unspecified' WHEN error_code IS NULL THEN NULL ELSE 'other' END", $bindings];
        }
        $column = $field === 'feature' ? 'feature_type' : $field;
        $sql = 'CASE';
        $bindings = [];
        foreach ($allowed as $value) {
            $sql .= ' WHEN '.$this->column($column).' = ? THEN ?';
            $bindings = [...$bindings, $value, $value];
        }

        return [$sql." ELSE 'other' END", $bindings];
    }

    public function column(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? $column : 'BINARY '.$column;
    }

    public function distribution($query, string $field): array
    {
        [$sql, $bindings] = $this->expression($field);

        return (clone $query)->selectRaw($sql.' AS label, COUNT(*) AS aggregate', $bindings)->groupBy('label')->orderBy('label')->get()
            ->map(fn ($row) => ['value' => $row->label, 'count' => (int) $row->aggregate])->all();
    }

    public function record(AiUsageLog $row): array
    {
        $feature = isset(AiConfiguration::FEATURES[$row->feature_type]) ? $row->feature_type : 'other';
        $provider = in_array($row->provider, ['gemini', 'synthetic'], true) ? $row->provider : 'other';
        $model = $row->model === null ? null : ($provider === 'synthetic' && $row->model === 'fixture-only' ? 'fixture-only'
            : ($provider === 'gemini' && in_array($row->model, app(AiConfiguration::class)->models(), true) ? $row->model : 'other'));
        $error = $row->error_code === null ? ($row->status === 'failed' ? 'unspecified' : null) : 'other';
        foreach (self::ERRORS as $category => $codes) {
            if (in_array($row->error_code, $codes, true)) {
                $error = $category;
                break;
            }
        }
        $input = $row->input_tokens !== null && $row->input_tokens >= 0 ? $row->input_tokens : null;
        $output = $row->output_tokens !== null && $row->output_tokens >= 0 ? $row->output_tokens : null;

        return ['id' => $row->id, 'feature' => $feature, 'provider' => $provider, 'model' => $model,
            'status' => in_array($row->status, ['pending', 'processing', 'completed', 'failed'], true) ? $row->status : 'other',
            'input_tokens' => $input, 'output_tokens' => $output, 'total_recorded_tokens' => $input !== null && $output !== null ? $input + $output : null,
            'estimated_cost' => $row->estimated_cost !== null && ! str_starts_with($row->estimated_cost, '-') ? $row->estimated_cost : null,
            'cost_currency' => preg_match('/^[A-Z]{3}$/D', $row->cost_currency ?? '') ? $row->cost_currency : null,
            'duration_ms' => $row->duration_ms !== null && $row->duration_ms >= 0 ? $row->duration_ms : null,
            'error_category' => $error, 'created_at' => $row->created_at?->toIso8601String(), 'verified_invoice' => false];
    }
}
