<?php

namespace App\Policies;

use App\Models\Account\User;
use App\Services\Account\AccountAccess;
use App\Services\Account\SocialBlocks;
use App\Services\Account\UserProfiles;

class PostPolicy
{
    public function __construct(private AccountAccess $accounts, private UserProfiles $profiles, private SocialBlocks $blocks) {}

    public function audiences(User $author): array
    {
        if (! $this->accounts->permits($author)) {
            return [];
        }

        $audiences = ['private'];
        if ($author->isAdult() && $author->email_verified_at?->lte(now())) {
            $audiences[] = 'followers';
            if ($this->profiles->publiclyVisible($author)) {
                $audiences[] = 'public';
            }
        }

        return $audiences;
    }

    public function readableAudiences(User $author, ?User $viewer): array
    {
        $audiences = $this->audiences($author);
        if ($viewer?->id === $author->id) {
            return $audiences;
        }
        if ($viewer && (! $this->accounts->permits($viewer) || $this->blocks->between($author->id, $viewer->id))) {
            return [];
        }

        $readable = in_array('public', $audiences, true) ? ['public'] : [];
        if ($viewer && in_array('followers', $audiences, true) && app(SocialRelationshipPolicy::class)->eligible($viewer)
            && $author->followerRelationships()->accepted()->where('follower_id', $viewer->id)->exists()) {
            $readable[] = 'followers';
        }

        return $readable;
    }
}
