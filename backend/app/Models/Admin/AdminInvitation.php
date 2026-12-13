<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminInvitation extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'auth_version' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public function isUsableFor(Admin $admin): bool
    {
        return $admin->isAdmin() && $admin->isActive()
            && $this->admin_id === $admin->id
            && $this->auth_version === $admin->auth_version
            && hash_equals($this->recipient_email, $admin->email)
            && $this->consumed_at === null && $this->revoked_at === null
            && $this->expires_at->isFuture()
            && match ($this->purpose) {
                'initial_enrollment' => ! $admin->recovery_required && ! $admin->hasTwoFactorEnabled(),
                'security_recovery' => $admin->recovery_required,
                default => false,
            };
    }
}
