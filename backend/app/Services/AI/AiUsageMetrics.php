<?php

namespace App\Services\AI;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class AiUsageMetrics
{
    public function summarize($query): array
    {
        $status = app(AiUsageProjection::class)->column('status');
        $row = (clone $query)->selectRaw("COUNT(*) AS total,
            COUNT(CASE WHEN $status = 'completed' THEN 1 END) AS completed,
            COUNT(CASE WHEN $status = 'failed' THEN 1 END) AS failed,
            COUNT(CASE WHEN $status = 'pending' THEN 1 END) AS pending,
            COUNT(CASE WHEN $status = 'processing' THEN 1 END) AS processing,
            SUM(CASE WHEN input_tokens >= 0 THEN input_tokens END) AS input_total,
            SUM(CASE WHEN output_tokens >= 0 THEN output_tokens END) AS output_total,
            SUM(CASE WHEN input_tokens >= 0 AND output_tokens >= 0 THEN input_tokens + output_tokens END) AS tokens_total,
            COUNT(CASE WHEN input_tokens IS NULL OR input_tokens < 0 THEN 1 END) AS unknown_input,
            COUNT(CASE WHEN output_tokens IS NULL OR output_tokens < 0 THEN 1 END) AS unknown_output,
            COUNT(CASE WHEN input_tokens IS NULL OR output_tokens IS NULL OR input_tokens < 0 OR output_tokens < 0 THEN 1 END) AS unknown_total,
            AVG(CASE WHEN duration_ms >= 0 THEN duration_ms END) AS average_duration,
            COUNT(CASE WHEN duration_ms IS NULL OR duration_ms < 0 THEN 1 END) AS unknown_duration")->first();
        $completeCosts = $this->validCosts(clone $query)->count();

        return ['requests' => (int) $row->total, 'completed' => (int) $row->completed, 'failed' => (int) $row->failed,
            'pending' => (int) $row->pending, 'processing' => (int) $row->processing,
            'recorded_input_tokens' => $row->input_total === null ? null : (int) $row->input_total,
            'recorded_output_tokens' => $row->output_total === null ? null : (int) $row->output_total,
            'recorded_total_tokens' => $row->tokens_total === null ? null : (int) $row->tokens_total,
            'unknown_input_requests' => (int) $row->unknown_input, 'unknown_output_requests' => (int) $row->unknown_output,
            'unknown_total_token_requests' => (int) $row->unknown_total, 'unknown_duration_requests' => (int) $row->unknown_duration,
            'average_recorded_duration_ms' => $row->average_duration === null ? null : round((float) $row->average_duration, 2),
            'unknown_cost_requests' => (int) $row->total - $completeCosts, 'estimated_costs' => $this->costs($query), 'verified_invoices_available' => false];
    }

    private function validCosts($query)
    {
        $query->whereNotNull('estimated_cost')->where('estimated_cost', '>=', '0.000000')->where('estimated_cost', '<=', '99999999.999999')->whereNotNull('cost_currency');

        return DB::connection()->getDriverName() === 'sqlite'
            ? $query->whereRaw("length(cost_currency) = 3 AND cost_currency GLOB '[A-Z][A-Z][A-Z]'")
            : $query->whereRaw("cost_currency REGEXP BINARY '^[A-Z]{3}$'");
    }

    private function costs($query): array
    {
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $value = 'estimated_cost';
        if ($sqlite) {
            // Fixed-scale text handles SQLite's scientific notation for tiny stored values.
            // Only the resulting integer millionths are summed; no floating-point money SUM.
            $text = "printf('%.6f', estimated_cost)";
            $dot = "instr($text, '.')";
            $value = "(CAST(substr($text,1,$dot-1) AS INTEGER)*1000000 + CAST(substr($text,$dot+1) AS INTEGER))";
        }
        $provider = app(AiUsageProjection::class)->column('provider');
        $rows = $this->validCosts(clone $query)->select('cost_currency')->selectRaw("CASE WHEN $provider = 'synthetic' THEN 1 ELSE 0 END AS synthetic,
            SUM($value) AS total, COUNT(*) AS aggregate")->groupBy('cost_currency', 'synthetic')->orderBy('cost_currency')->orderBy('synthetic')->get();

        return $rows->map(fn ($row) => ['currency' => $row->cost_currency, 'is_synthetic' => (int) $row->synthetic === 1,
            'recorded_requests' => (int) $row->aggregate, 'estimated_amount' => (string) ($sqlite
                ? BigDecimal::of((string) $row->total)->withPointMovedLeft(6) : BigDecimal::of((string) $row->total))->toScale(6), 'verified_invoice' => false])->all();
    }
}
