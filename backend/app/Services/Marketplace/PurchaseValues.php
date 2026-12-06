<?php

namespace App\Services\Marketplace;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class PurchaseValues
{
    public function grouped($query): array
    {
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $value = 'price_at_purchase';
        if ($sqlite) {
            // SQLite has no native DECIMAL aggregation: parse its decimal text into integer thousandths.
            $text = 'CAST(price_at_purchase AS TEXT)';
            $dot = "instr($text, '.')";
            $value = "(CASE WHEN $dot = 0 THEN CAST($text AS INTEGER)*1000 ELSE CAST(substr($text,1,$dot-1) AS INTEGER)*1000 + CAST(substr(substr($text,$dot+1)||'000',1,3) AS INTEGER) END)";
        }
        $rows = (clone $query)->select('currency', 'is_demo')->selectRaw("SUM($value) AS total, COUNT(*) AS aggregate")
            ->groupBy('currency', 'is_demo')->orderBy('currency')->orderBy('is_demo')->get();

        return $rows->map(fn ($row) => ['currency' => $row->currency, 'is_demo' => (bool) $row->is_demo,
            'purchase_count' => (int) $row->aggregate, 'recorded_purchase_value' => ($sqlite ? BigDecimal::of((string) $row->total)->withPointMovedLeft(3) : BigDecimal::of((string) $row->total))->toScale(3)->__toString(),
            'is_revenue' => false])->all();
    }
}
