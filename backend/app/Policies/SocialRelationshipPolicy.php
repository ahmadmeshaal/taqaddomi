<?php

namespace App\Policies;

use App\Models\Account\User;
use App\Models\Tracking\Tracker;
use App\Services\Account\AccountAccess;
use App\Services\Account\SocialBlocks;
use App\Services\Admin\ModerationContentAccess;
use App\Services\Tracking\ManageTrackers;

class SocialRelationshipPolicy
{
    public function __construct(private AccountAccess $access) {}

    public function eligible(User $user): bool
    {
        return $user->date_of_birth !== null && $user->email_verified_at?->lte(now()) && $this->access->permits($user);
    }

    public function followUser(User $actor, User $target): bool
    {
        return $actor->id !== $target->id && $this->eligible($actor) && $this->eligible($target)
            && ! app(SocialBlocks::class)->between($actor->id, $target->id);
    }

    public function followTracker(User $actor, Tracker $tracker): bool
    {
        return $actor->id !== $tracker->user_id && $actor->isAdult() && $this->eligible($actor)
            && in_array($tracker->type, ['journey', 'habit'], true)
            && app(ManageTrackers::class)->visible($tracker, $actor)
            && ! app(ModerationContentAccess::class)->restricted($tracker);
    }
}
