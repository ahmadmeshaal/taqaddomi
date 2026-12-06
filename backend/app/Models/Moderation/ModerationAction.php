<?php

namespace App\Models\Moderation;

use App\Models\Admin\Admin;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ModerationAction extends Model
{
    use HasFactory, ValidatesModerationTargets;

    protected $table = 'moderation_actions';

    protected static function supportedTargetTypes(): array
    {
        return [...self::TARGET_TYPES, 'book'];
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'report_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'revoked_by');
    }

    public function target(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'target_type', 'target_id');
    }

    public function appeals(): HasMany
    {
        return $this->hasMany(AccountAppeal::class, 'moderation_action_id');
    }

    protected function targetType(): Attribute
    {
        return $this->allowedTargetTypeAttribute();
    }

    public function scopeEffectiveAt(Builder $query, DateTimeInterface|string $time): Builder
    {
        return $query->where('status', 'active')
            ->where('action_type', '<>', 'warning')
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $time))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $time));
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('status', 'expired')->orWhere('ends_at', '<=', now()));
    }

    public function scopeRevoked(Builder $query): Builder
    {
        return $query->where('status', 'revoked');
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('action_type', $type);
    }
}
