<?php

namespace App\Models\Tracking;

use App\Models\Media\EntryMedia;
use App\Models\Social\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Entry extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'entries';

    protected $hidden = ['habit_request_key', 'habit_request_fingerprint'];

    protected $fillable = ['title', 'content', 'duration_minutes', 'visibility'];

    protected function casts(): array
    {
        return [
            'activity_date' => 'date',
            'original_local_date' => 'date',
            'duration_minutes' => 'integer',
            'streak_eligible' => 'boolean',
            'is_habit_check_in' => 'boolean',
        ];
    }

    public function tracker(): BelongsTo
    {
        return $this->belongsTo(Tracker::class, 'tracker_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EntryMedia::class, 'entry_id')->orderBy('sort_order')->orderBy('id');
    }

    public function post(): HasOne
    {
        return $this->hasOne(Post::class, 'entry_id');
    }

    public function scopeShared(Builder $query): Builder
    {
        return $query->where('visibility', 'shared');
    }

    public function scopePrivateEntries(Builder $query): Builder
    {
        return $query->where('visibility', 'private');
    }

    public function scopeStreakEligible(Builder $query): Builder
    {
        return $query->where('streak_eligible', true);
    }
}
