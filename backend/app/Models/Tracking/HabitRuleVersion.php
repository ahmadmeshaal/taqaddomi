<?php

namespace App\Models\Tracking;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HabitRuleVersion extends Model
{
    use HasFactory;

    protected $table = 'habit_rule_versions';

    protected function casts(): array
    {
        return [
            'weekdays' => 'array',
            'target_count' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function tracker(): BelongsTo
    {
        return $this->belongsTo(Tracker::class, 'tracker_id');
    }

    public function scopeEffectiveOn(Builder $query, DateTimeInterface|string $date): Builder
    {
        return $query->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $end) => $end->whereNull('effective_to')->orWhereDate('effective_to', '>', $date));
    }
}
