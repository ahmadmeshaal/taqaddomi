<?php

namespace App\Services\Account;

use App\Models\Account\User;
use App\Models\Account\UserSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserProfiles
{
    public function settings(User $user): UserSetting
    {
        $settings = $user->settings()->firstOrCreate([], [
            'locale' => 'ar', 'theme' => 'system', 'timezone' => 'Asia/Amman', 'messaging_privacy' => 'nobody',
            'notification_preferences' => ['social' => true, 'messages' => true, 'security' => true, 'reminders' => false, 'marketing' => false],
            'onboarding_state' => ['current_step' => 0, 'completed' => false, 'skipped' => false, 'dismissed' => false],
        ]);
        $settings->notification_preferences = array_replace($settings->notification_preferences ?? [], ['security' => true]);
        if (! $user->isAdult()) {
            $settings->messaging_privacy = 'nobody';
        }

        return $settings;
    }

    public function publiclyVisible(User $user, ?User $viewer = null): bool
    {
        if ($user->account_visibility !== 'public' || ! $user->email_verified_at?->lte(now()) || ! $user->isAdult()
            || ! app(AccountAccess::class)->permits($user)) {
            return false;
        }

        return ! $viewer || ! DB::table('blocks')->where(fn ($q) => $q->where('blocker_id', $viewer->id)->where('blocked_id', $user->id))
            ->orWhere(fn ($q) => $q->where('blocker_id', $user->id)->where('blocked_id', $viewer->id))->exists();
    }

    public function profile(User $user, bool $owner = false): array
    {
        $result = ['id' => $user->id, 'full_name' => $user->full_name, 'username' => $user->username,
            'avatar_url' => $user->avatar_media_id ? '/api/v1/user/profiles/'.$user->username.'/images/avatar?v='.$user->avatar_media_id : null,
            'cover_url' => $user->cover_media_id ? '/api/v1/user/profiles/'.$user->username.'/images/cover?v='.$user->cover_media_id : null];
        $preferences = $user->profile_preferences ?? [];
        foreach (['bio', 'occupation', 'country', 'city', 'external_links'] as $field) {
            $key = $field === 'external_links' ? 'links' : $field;
            if ($owner || ($preferences['show_'.$key] ?? false)) {
                if (! $owner && ! $user->isAdult() && in_array($field, ['city', 'external_links'])) {
                    continue;
                }
                $result[$field] = $user->$field;
                if ($field === 'external_links') {
                    $result[$field] = array_values(array_filter($user->external_links ?? [], fn ($url) => is_string($url)
                        && filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'])));
                }
            }
        }
        if ($owner || ($preferences['show_interests'] ?? false)) {
            $result['interests'] = $user->interests()->where('is_active', true)->get(['categories.id', 'name_ar', 'name_en', 'icon'])->toArray();
        }
        if ($owner) {
            $result += ['account_visibility' => $user->account_visibility, 'profile_preferences' => $preferences,
                'can_publish_profile' => $user->isAdult() && (bool) $user->email_verified_at?->lte(now()),
                'can_add_links' => $user->isAdult(), 'username_changed_at' => $user->username_changed_at?->toIso8601String()];
        }

        return $result;
    }

    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_unless(app(AccountAccess::class)->permits($locked, $user->auth_version), 403);
            if (($data['account_visibility'] ?? null) === 'public' && (! $locked->isAdult() || ! $locked->email_verified_at?->lte(now()))) {
                throw ValidationException::withMessages(['account_visibility' => 'Only verified adults may publish a public profile.']);
            }
            if (! $locked->isAdult() && ! empty($data['external_links'])) {
                throw ValidationException::withMessages(['external_links' => 'External links are not available for this account.']);
            }
            if ($locked->account_visibility === 'public' && ($data['account_visibility'] ?? null) === 'private') {
                $this->makeContentPrivate($locked);
            }
            $locked->forceFill($data)->save();

            return $locked;
        });
    }

    public function makeContentPrivate(User $user): void
    {
        // Called while holding the user lock. Restoring account visibility must
        // never republish old content; future sharing remains an explicit action.
        $trackers = DB::table('trackers')->where('user_id', $user->id)->pluck('id');
        DB::table('trackers')->whereIn('id', $trackers)->where('visibility', 'shared')->update(['visibility' => 'private', 'updated_at' => now()]);
        DB::table('entries')->whereIn('tracker_id', $trackers)->where('visibility', 'shared')->update(['visibility' => 'private', 'updated_at' => now()]);
        DB::table('posts')->where('user_id', $user->id)->where('status', 'published')->update(['status' => 'unpublished', 'unpublished_at' => now(), 'updated_at' => now()]);
    }

    public function setInterests(User $user, array $ids): void
    {
        // Recheck selectable categories under lock, not only before the transaction.
        $active = DB::table('categories')->whereIn('id', $ids)->where('is_active', true)->orderBy('id')->lockForUpdate()->pluck('id')->count();
        if ($active !== count($ids)) {
            throw ValidationException::withMessages(['interests' => 'Choose currently active categories only.']);
        }
        $user->interests()->sync($ids);
    }
}
