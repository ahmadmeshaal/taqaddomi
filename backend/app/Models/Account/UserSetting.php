<?php

namespace App\Models\Account;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSetting extends Model
{
    use HasFactory;

    protected $table = 'user_settings';

    protected $fillable = [
        'locale',
        'theme',
        'timezone',
        'messaging_privacy',
        'notification_preferences',
        'onboarding_state',
    ];

    protected function casts(): array
    {
        return [
            'notification_preferences' => 'array',
            'onboarding_state' => 'array',
            'ai_consent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function hasAiConsent(): bool
    {
        return $this->ai_consent_at !== null;
    }
}
