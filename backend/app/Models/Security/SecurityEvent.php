<?php

namespace App\Models\Security;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityEvent extends Model
{
    use HasFactory;

    protected $table = 'security_events';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'admin_id',
        'event_type',
        'ip_address',
        'user_agent',
        'metadata',
        'occurred_at',
    ];

    protected $hidden = ['ip_address', 'user_agent', 'metadata'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    public function scopeForUsers(Builder $query): Builder
    {
        return $query->whereNotNull('user_id');
    }

    public function scopeForAdmins(Builder $query): Builder
    {
        return $query->whereNotNull('admin_id');
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('event_type', $type);
    }
}
