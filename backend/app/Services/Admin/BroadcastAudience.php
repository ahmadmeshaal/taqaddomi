<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Services\Commerce\PlanConfiguration;
use App\Services\Commerce\SubscriptionEntitlements;
use App\Services\Creator\CreatorEligibility;
use Illuminate\Database\Eloquent\Builder;

class BroadcastAudience
{
    public const TYPES = ['regular_users', 'adult_users', 'creators', 'premium_subscribers'];

    public function query(string $audience): Builder
    {
        abort_unless(in_array($audience, self::TYPES, true), 422);
        $users = app(CreatorEligibility::class)->eligibleUsers();
        if ($audience === 'creators') {
            $users->whereIn('id', app(CreatorEligibility::class)->eligibleProfiles()->select('user_id'));
        } elseif ($audience === 'premium_subscribers') {
            $users->whereIn('id', app(SubscriptionEntitlements::class)->candidates()->select('user_id'));
        }

        return $users;
    }

    public function permits(User $user, string $audience): bool
    {
        if (! app(CreatorEligibility::class)->accountEligible($user)) {
            return false;
        }
        $preferences = $user->settings?->notification_preferences;
        if (is_array($preferences) && (($preferences['system_broadcasts'] ?? true) === false)) {
            return false;
        }
        if ($audience === 'creators') {
            return $user->creatorProfile !== null && app(CreatorEligibility::class)->permits($user->creatorProfile);
        }
        if ($audience === 'premium_subscribers') {
            $subscription = app(SubscriptionEntitlements::class)->candidates()->where('user_id', $user->id)->with('plan:id,slug')->first();

            return $subscription !== null && app(PlanConfiguration::class)->validSnapshot($subscription);
        }

        return in_array($audience, ['regular_users', 'adult_users'], true);
    }

    public function count(string $audience): int
    {
        $count = 0;
        $this->query($audience)->with(['settings', 'creatorProfile'])->select('users.*')->chunkById(200, function ($users) use (&$count, $audience) {
            foreach ($users as $user) {
                $count += (int) $this->permits($user, $audience);
            }
        });

        return $count;
    }
}
