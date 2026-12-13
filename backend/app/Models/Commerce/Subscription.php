<?php

namespace App\Models\Commerce;

use App\Models\Account\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    use HasFactory;

    protected $table = 'subscriptions';

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'is_demo' => 'boolean',
            'terms_snapshot' => 'array',
            'terms_captured_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function scopeDemo(Builder $query): Builder
    {
        return $query->where('is_demo', true);
    }

    public function scopeEffectiveAt(Builder $query, DateTimeInterface|string $time): Builder
    {
        return $query->where('status', 'active')
            ->where('starts_at', '<=', $time)
            ->whereHas('plan')
            ->where(fn (Builder $q) => $q->whereNull('cancelled_at')->orWhere('cancelled_at', '>', $time))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $time));
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('status', 'expired')->orWhere('ends_at', '<=', now()));
    }

    public function scopeCancelled(Builder $query): Builder
    {
        return $query->where('status', 'cancelled');
    }
}
