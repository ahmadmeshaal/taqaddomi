<?php

namespace App\Models\Tracking;

use App\Models\Account\User;
use App\Models\AI\AiInsight;
use App\Models\Creator\Book;
use App\Models\Media\MediaAsset;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tracker extends Model
{
    use HasFactory;

    protected $table = 'trackers';

    protected $fillable = [
        'category_id',
        'title',
        'description',
        'target_date',
        'visibility',
        'cover_media_id',
        'color',
        'icon',
        'show_private_activity',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'target_date' => 'date',
            'completed_at' => 'datetime',
            'completed_on' => 'date',
            'archived_at' => 'datetime',
            'show_private_activity' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'cover_media_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'tracker_tags', 'tracker_id', 'tag_id')
            ->withTimestamps();
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'tracker_id');
    }

    public function habitRules(): HasMany
    {
        return $this->hasMany(HabitRuleVersion::class, 'tracker_id');
    }

    public function statusEvents(): HasMany
    {
        return $this->hasMany(TrackerStatusEvent::class, 'tracker_id');
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tracker_follows', 'tracker_id', 'user_id')
            ->withTimestamps();
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class, 'tracker_id');
    }

    public function aiInsights(): HasMany
    {
        return $this->hasMany(AiInsight::class, 'tracker_id');
    }

    public function books(): HasMany
    {
        return $this->hasMany(Book::class, 'source_tracker_id');
    }

    public function isJourney(): bool
    {
        return $this->type === 'journey';
    }

    public function isHabit(): bool
    {
        return $this->type === 'habit';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function localToday(): CarbonImmutable
    {
        return CarbonImmutable::today($this->timezone);
    }

    public function elapsedDays(CarbonImmutable $today): ?int
    {
        $start = CarbonImmutable::parse($this->start_date->toDateString(), $this->timezone);

        return $today->lt($start) ? null : 1 + (int) $start->diffInDays($today);
    }

    public function canAcceptEntries(): bool
    {
        return $this->status === 'active' && ! $this->isArchived();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active')->whereNull('archived_at');
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', 'completed');
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->whereNotNull('archived_at');
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function scopeJourneys(Builder $query): Builder
    {
        return $query->where('type', 'journey');
    }

    public function scopeHabits(Builder $query): Builder
    {
        return $query->where('type', 'habit');
    }

    public function scopeShared(Builder $query): Builder
    {
        return $query->where('visibility', 'shared');
    }

    public function scopePrivateTrackers(Builder $query): Builder
    {
        return $query->where('visibility', 'private');
    }
}
