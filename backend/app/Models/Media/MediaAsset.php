<?php

namespace App\Models\Media;

use App\Models\Account\User;
use App\Models\Messaging\Message;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MediaAsset extends Model
{
    use HasFactory;

    protected $table = 'media_assets';

    protected $hidden = ['storage_disk', 'storage_path', 'processing_error'];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function entryAttachments(): HasMany
    {
        return $this->hasMany(EntryMedia::class, 'media_asset_id');
    }

    public function postAttachments(): HasMany
    {
        return $this->hasMany(PostMedia::class, 'media_asset_id');
    }

    public function messageAttachments(): HasMany
    {
        return $this->hasMany(Message::class, 'media_asset_id');
    }

    public function scopeReady(Builder $query): Builder
    {
        return $query->where('processing_status', 'ready');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('processing_status', 'pending');
    }

    public function scopeProcessing(Builder $query): Builder
    {
        return $query->where('processing_status', 'processing');
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('processing_status', 'failed');
    }
}
