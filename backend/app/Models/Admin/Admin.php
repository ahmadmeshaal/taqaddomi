<?php

namespace App\Models\Admin;

use App\Models\Commerce\ProductVersion;
use App\Models\Creator\CreatorApplication;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Security\SecurityEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Admin extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'admins';

    protected $fillable = ['full_name', 'username', 'email', 'password', 'auth_version'];

    protected $hidden = ['password', 'super_admin_slot'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'auth_version' => 'integer',
            'recovery_required' => 'boolean',
        ];
    }

    public function twoFactor(): HasOne
    {
        return $this->hasOne(AdminTwoFactor::class, 'admin_id');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(AdminInvitation::class);
    }

    public function securityEvents(): HasMany
    {
        return $this->hasMany(SecurityEvent::class, 'admin_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id');
    }

    public function updatedSettings(): HasMany
    {
        return $this->hasMany(SystemSetting::class, 'updated_by');
    }

    public function reviewedCreatorApplications(): HasMany
    {
        return $this->hasMany(CreatorApplication::class, 'reviewed_by');
    }

    public function reviewedProductVersions(): HasMany
    {
        return $this->hasMany(ProductVersion::class, 'reviewed_by');
    }

    public function reviewedReports(): HasMany
    {
        return $this->hasMany(Report::class, 'reviewed_by');
    }

    public function moderationActions(): HasMany
    {
        return $this->hasMany(ModerationAction::class, 'admin_id');
    }

    public function revokedModerationActions(): HasMany
    {
        return $this->hasMany(ModerationAction::class, 'revoked_by');
    }

    public function reviewedAppeals(): HasMany
    {
        return $this->hasMany(AccountAppeal::class, 'reviewed_by');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isActive(): bool
    {
        return $this->is_active;
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->twoFactor?->confirmed_at !== null;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }

    public function scopeSuperAdmins(Builder $query): Builder
    {
        return $query->where('role', 'super_admin');
    }

    public function scopeOrdinaryAdmins(Builder $query): Builder
    {
        return $query->where('role', 'admin');
    }
}
