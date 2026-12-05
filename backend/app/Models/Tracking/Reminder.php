<?php

namespace App\Models\Tracking;

use App\Models\Account\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reminder extends Model
{
    use HasFactory;

    protected $table = 'reminders';

    protected $fillable = ['local_time', 'timezone', 'schedule'];

    protected function casts(): array
    {
        return [
            'schedule' => 'array',
            'next_run_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function tracker(): BelongsTo
    {
        return $this->belongsTo(Tracker::class, 'tracker_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeDue(Builder $query, DateTimeInterface|string $time): Builder
    {
        return $query->where('is_active', true)->where('next_run_at', '<=', $time);
    }
}
