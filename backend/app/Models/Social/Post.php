<?php

namespace App\Models\Social;

use App\Models\Account\User;
use App\Models\Media\PostMedia;
use App\Models\Messaging\Message;
use App\Models\Tracking\Entry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Post extends Model
{
    use HasFactory;

    protected $table = 'posts';

    protected $fillable = ['content'];

    protected $attributes = ['visibility' => 'public'];

    protected $hidden = ['client_request_id', 'request_fingerprint'];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'unpublished_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'entry_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PostMedia::class, 'post_id')->orderBy('sort_order')->orderBy('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'post_id');
    }

    public function rootComments(): HasMany
    {
        return $this->hasMany(Comment::class, 'post_id')->whereNull('parent_id');
    }

    public function reactedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'reactions', 'post_id', 'user_id')
            ->withPivot('type')
            ->withTimestamps();
    }

    public function savedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_posts', 'post_id', 'user_id')
            ->withTimestamps();
    }

    public function sharedMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'shared_post_id');
    }

    public function isStandalone(): bool
    {
        return $this->entry_id === null;
    }

    public function isEntryLinked(): bool
    {
        return $this->entry_id !== null;
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function scopeUnpublished(Builder $query): Builder
    {
        return $query->where('status', 'unpublished');
    }

    public function scopeRemoved(Builder $query): Builder
    {
        return $query->where('status', 'removed');
    }

    public function scopeStandalone(Builder $query): Builder
    {
        return $query->whereNull('entry_id');
    }

    public function scopeEntryLinked(Builder $query): Builder
    {
        return $query->whereNotNull('entry_id');
    }
}
