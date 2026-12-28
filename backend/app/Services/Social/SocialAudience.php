<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Social\Post;
use App\Models\Social\UserFollow;
use App\Policies\SocialRelationshipPolicy;
use App\Services\Account\AccountAccess;
use App\Services\Account\SocialBlocks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SocialAudience
{
    public function __construct(private AccountAccess $accounts, private SocialBlocks $blocks, private SocialRelationshipPolicy $relationships) {}

    public function adults(Builder $users, ?User $viewer): Builder
    {
        $query = $this->accounts->restrictToPermitted($users)
            ->where('email_verified_at', '<=', now())->where('date_of_birth', '<=', today()->subYearsNoOverflow(18)->toDateString());
        if (DB::getDriverName() === 'sqlite') {
            $query->whereRaw("date(users.date_of_birth, '+0 days') = substr(users.date_of_birth, 1, 10)");
        }
        if ($viewer) {
            $query->whereNotIn('users.id', $this->blocks->blockedIds($viewer->id));
        }

        return $query;
    }

    public function acceptedFollowing(?User $viewer): Builder
    {
        $query = UserFollow::accepted()->select('following_id');

        return $viewer && $this->relationships->eligible($viewer)
            ? $query->where('follower_id', $viewer->id) : $query->whereRaw('1 = 0');
    }

    public function visibleAuthors(Builder $users, ?User $viewer): Builder
    {
        $followed = $this->acceptedFollowing($viewer);

        return $this->adults($users, $viewer)->where(function (Builder $audience) use ($viewer, $followed) {
            $audience->publicAccounts()->orWhereIn('users.id', $followed);
            if ($viewer) {
                $audience->orWhere('users.id', $viewer->id);
            }
        });
    }

    public function visibleContributors(Builder $users, Post $post, ?User $viewer): Builder
    {
        $query = $this->visibleAuthors($users, $viewer)->whereNotIn('users.id', $this->blocks->blockedIds($post->user_id));
        if ($post->visibility === 'followers') {
            $followers = UserFollow::accepted()->where('following_id', $post->user_id)->select('follower_id');
            $query->where(fn (Builder $audience) => $audience->whereKey($post->user_id)->orWhereIn('users.id', $followers));
        }

        return $query;
    }
}
