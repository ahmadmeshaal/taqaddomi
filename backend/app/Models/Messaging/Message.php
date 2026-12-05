<?php

namespace App\Models\Messaging;

use App\Models\Account\User;
use App\Models\Media\MediaAsset;
use App\Models\Social\Post;
use App\Models\Tracking\Tracker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Message extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'messages';

    protected $hidden = ['content'];

    protected function casts(): array
    {
        return [
            'deleted_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }

    public function sharedPost(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'shared_post_id');
    }

    public function sharedTracker(): BelongsTo
    {
        return $this->belongsTo(Tracker::class, 'shared_tracker_id');
    }

    public function scopeTextMessages(Builder $query): Builder
    {
        return $query->where('type', 'text');
    }

    public function scopeImageMessages(Builder $query): Builder
    {
        return $query->where('type', 'image');
    }

    public function scopeLinkMessages(Builder $query): Builder
    {
        return $query->where('type', 'link');
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }
}
