<?php

namespace App\Models\Commerce;

use App\Models\Admin\Admin;
use App\Models\Media\MediaAsset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVersion extends Model
{
    use HasFactory;

    protected $table = 'product_versions';

    protected $hidden = ['rejection_reason'];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'price' => 'decimal:3',
            'reviewed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'assigned_at' => 'datetime',
            'approved_book_revision' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function fileMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'file_media_id');
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'cover_media_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'product_version_id');
    }

    public function scopeDrafts(Builder $query): Builder
    {
        return $query->where('status', 'draft');
    }

    public function scopePendingReview(Builder $query): Builder
    {
        return $query->where('status', 'pending_review');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected(Builder $query): Builder
    {
        return $query->where('status', 'rejected');
    }

    public function scopeWithdrawn(Builder $query): Builder
    {
        return $query->where('status', 'withdrawn');
    }
}
