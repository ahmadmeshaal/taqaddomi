<?php

namespace App\Models\Account;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Database\Factories\UserFactory;
use App\Models\Security\SecurityEvent;
use Illuminate\Database\Eloquent\Relations\HasMany;




class User extends Authenticatable
{

    use HasFactory, Notifiable;

    protected $fillable = [
        'full_name',
        'username',
        'email',
        'password',
        'date_of_birth',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'verification_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'date_of_birth' => 'date',
            'password' => 'hashed',
            'external_links' => 'array',
            'profile_preferences' => 'array',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function securityEvents(): HasMany
    {
        return $this->hasMany(SecurityEvent::class);
    }
    
    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
