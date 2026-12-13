<?php

namespace App\Models\Account;

use App\Models\AI\AiInsight;
use App\Models\AI\AiUsageLog;
use App\Models\Commerce\Purchase;
use App\Models\Commerce\Subscription;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use App\Models\Media\MediaAsset;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\Report;
use App\Models\Security\SecurityEvent;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Social\UserFollow;
use App\Models\Tracking\Category;
use App\Models\Tracking\Reminder;
use App\Models\Tracking\Tracker;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'full_name',
        'username',
        'email',
        'password',
        'date_of_birth',
        'auth_version',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'verification_token_hash',
        'pending_email',
        'verification_expires_at',
        'verification_purpose',
        'date_of_birth',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'date_of_birth' => 'date',
            'email_verified_at' => 'datetime',
            'external_links' => 'array',
            'profile_preferences' => 'array',
            'verification_expires_at' => 'datetime',
            'username_changed_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'privacy_acknowledged_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'auth_version' => 'integer',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    public function identities(): HasMany
    {
        return $this->hasMany(UserIdentity::class, 'user_id');
    }

    public function settings(): HasOne
    {
        return $this->hasOne(UserSetting::class, 'user_id');
    }

    public function usernameRecords(): HasMany
    {
        return $this->hasMany(UsernameRegistry::class, 'user_id');
    }

    public function dataExports(): HasMany
    {
        return $this->hasMany(DataExport::class, 'user_id');
    }

    public function securityEvents(): HasMany
    {
        return $this->hasMany(SecurityEvent::class, 'user_id');
    }

    public function avatarMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'avatar_media_id');
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'cover_media_id');
    }

    public function mediaAssets(): HasMany
    {
        return $this->hasMany(MediaAsset::class, 'uploaded_by');
    }

    public function trackers(): HasMany
    {
        return $this->hasMany(Tracker::class, 'user_id');
    }

    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'user_interests', 'user_id', 'category_id')
            ->withTimestamps();
    }

    public function followedTrackers(): BelongsToMany
    {
        return $this->belongsToMany(Tracker::class, 'tracker_follows', 'user_id', 'tracker_id')
            ->withTimestamps();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'user_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'user_id');
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'user_follows', 'following_id', 'follower_id')
            ->withPivot('status', 'accepted_at')
            ->wherePivot('status', 'accepted')
            ->withTimestamps();
    }

    public function following(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'user_follows', 'follower_id', 'following_id')
            ->withPivot('status', 'accepted_at')
            ->wherePivot('status', 'accepted')
            ->withTimestamps();
    }

    public function followerRelationships(): HasMany
    {
        return $this->hasMany(UserFollow::class, 'following_id');
    }

    public function followingRelationships(): HasMany
    {
        return $this->hasMany(UserFollow::class, 'follower_id');
    }

    public function reactedPosts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'reactions', 'user_id', 'post_id')
            ->withPivot('type')
            ->withTimestamps();
    }

    public function savedPosts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'saved_posts', 'user_id', 'post_id')
            ->withTimestamps();
    }

    public function blockedUsers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'blocks', 'blocker_id', 'blocked_id')
            ->withTimestamps();
    }

    public function blockedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'blocks', 'blocked_id', 'blocker_id')
            ->withTimestamps();
    }

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants', 'user_id', 'conversation_id')
            ->withPivot('last_read_message_id', 'joined_at');
    }

    public function sentMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function aiInsights(): HasMany
    {
        return $this->hasMany(AiInsight::class, 'user_id');
    }

    public function aiUsageLogs(): HasMany
    {
        return $this->hasMany(AiUsageLog::class, 'user_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'user_id');
    }

    public function creatorApplications(): HasMany
    {
        return $this->hasMany(CreatorApplication::class, 'user_id');
    }

    public function creatorProfile(): HasOne
    {
        return $this->hasOne(CreatorProfile::class, 'user_id');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'buyer_id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class, 'user_id');
    }

    public function submittedReports(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }

    public function accountAppeals(): HasMany
    {
        return $this->hasMany(AccountAppeal::class, 'user_id');
    }

    public function isActive(): bool
    {
        return $this->account_status === 'active';
    }

    public function isSuspended(): bool
    {
        return $this->account_status === 'suspended';
    }

    public function isBanned(): bool
    {
        return $this->account_status === 'banned';
    }

    public function isPrivate(): bool
    {
        return $this->account_visibility === 'private';
    }

    public function isAdult(): bool
    {
        $birthDate = $this->getAttributes()['date_of_birth'] ?? null;
        if (! is_string($birthDate) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d)?$/D', $birthDate, $parts)) {
            return false;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            && $this->date_of_birth->copy()->startOfDay()->addYearsNoOverflow(18)->lte(today());
    }

    public function isMinor(): bool
    {
        return isset($this->getAttributes()['date_of_birth']) && ! $this->isAdult();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('account_status', 'active');
    }

    public function scopeSuspended(Builder $query): Builder
    {
        return $query->where('account_status', 'suspended');
    }

    public function scopeBanned(Builder $query): Builder
    {
        return $query->where('account_status', 'banned');
    }

    public function scopeVerified(Builder $query): Builder
    {
        return $query->whereNotNull('email_verified_at');
    }

    public function scopePublicAccounts(Builder $query): Builder
    {
        return $query->where('account_visibility', 'public');
    }
}
