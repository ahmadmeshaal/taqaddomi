<?php

namespace App\Models\Creator;

use App\Models\Commerce\Product;
use App\Models\Media\MediaAsset;
use App\Models\Tracking\Tracker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Book extends Model
{
    use HasFactory;

    protected $table = 'books';

    protected $fillable = ['title', 'description', 'language'];

    protected $hidden = ['source_manifest'];

    protected function casts(): array
    {
        return [
            'source_manifest' => 'array',
            'revision' => 'integer',
            'exported_revision' => 'integer',
            'exported_at' => 'datetime',
        ];
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function sourceTracker(): BelongsTo
    {
        return $this->belongsTo(Tracker::class, 'source_tracker_id');
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(BookChapter::class, 'book_id')->orderBy('sort_order')->orderBy('id');
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'cover_media_id');
    }

    public function pdfMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'pdf_media_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'book_id');
    }

    public function hasCurrentPdf(): bool
    {
        return $this->pdf_media_id !== null && $this->export_status === 'completed'
            && $this->exported_revision !== null && $this->revision === $this->exported_revision;
    }

    public function scopeDrafts(Builder $query): Builder
    {
        return $query->where('status', 'draft');
    }

    public function scopeGenerating(Builder $query): Builder
    {
        return $query->where('status', 'generating');
    }

    public function scopeReady(Builder $query): Builder
    {
        return $query->where('status', 'ready');
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', 'failed');
    }
}
