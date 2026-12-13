<?php

namespace App\Models\Creator;

use App\Models\Account\User;
use App\Models\Commerce\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreatorProfile extends Model
{
    use HasFactory;

    protected $table = 'creator_profiles';

    protected $fillable = ['expertise', 'professional_bio', 'public_author_name'];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function books(): HasMany
    {
        return $this->hasMany(Book::class, 'creator_profile_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'creator_profile_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function scopeSuspended(Builder $query): Builder
    {
        return $query->where('status', 'suspended');
    }

    public function scopeRevoked(Builder $query): Builder
    {
        return $query->where('status', 'revoked');
    }
}
