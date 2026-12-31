<?php

namespace App\Services\Account;

use App\Models\Account\User;
use App\Models\Social\Comment;
use App\Models\Social\UserFollow;
use App\Models\Tracking\Tracker;
use App\Policies\SocialRelationshipPolicy;
use App\Services\Social\PostAccess;
use App\Services\Social\SocialAudience;
use App\Services\Tracking\JourneyEntryAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class NotificationVisibility
{
    private const ACTOR = 'notifications.data->actor_id';

    public function __construct(
        private UserNotifications $notifications,
        private AccountAccess $accounts,
        private SocialRelationshipPolicy $relationships,
        private SocialBlocks $blocks,
        private UserProfiles $profiles,
        private PostAccess $posts,
        private SocialAudience $audience,
        private JourneyEntryAccess $restrictions,
    ) {}

    public function forUser(User $viewer): Builder
    {
        $inbox = $viewer->notifications()->getQuery()->reorder();
        if (! $this->accounts->permits($viewer)) {
            return $inbox->whereRaw('1 = 0');
        }

        return $inbox->where(function (Builder $channels) use ($viewer) {
            $channels->whereRaw('1 = 0');
            if ($this->notifications->enabled($viewer, 'reminders')) {
                $channels->orWhere(fn (Builder $reminder) => $reminder->where('notifications.type', UserNotifications::REMINDER)
                    ->whereIn('notifications.data->tracker_id', Tracker::active()->where('user_id', $viewer->id)
                        ->whereNotIn('trackers.id', $this->restrictions->restrictedTargets('tracker'))->select('trackers.id')));
            }
            if ($this->notifications->enabled($viewer, 'social')) {
                $channels->orWhere(fn (Builder $social) => $this->social($social, $viewer));
            }
        });
    }

    private function social(Builder $query, User $viewer): void
    {
        $actors = $this->accounts->restrictToPermitted(User::query())->whereNotNull('date_of_birth')
            ->where('email_verified_at', '<=', now())->whereNotIn('users.id', $this->blocks->blockedIds($viewer->id))
            ->whereKeyNot($viewer->id)->select('users.id');

        $query->whereIn(self::ACTOR, $actors)->where(function (Builder $types) use ($viewer) {
            $types->where(fn (Builder $post) => $this->postInteractions($post, $viewer));
            if ($this->relationships->eligible($viewer)) {
                $types->orWhere(fn (Builder $follow) => $this->userFollows($follow, $viewer));
            }
            if ($this->profiles->publiclyVisible($viewer)) {
                $types->orWhere(fn (Builder $follow) => $this->trackerFollows($follow, $viewer));
            }
        });
    }

    private function userFollows(Builder $query, User $viewer): void
    {
        $edge = UserFollow::whereColumn('user_follows.id', 'notifications.data->follow_id');

        $query->where(function (Builder $events) use ($edge, $viewer) {
            foreach ([UserNotifications::FOLLOW => 'accepted', UserNotifications::REQUEST => 'pending'] as $type => $status) {
                $events->orWhere(fn (Builder $event) => $event->where('notifications.type', $type)
                    ->whereExists((clone $edge)->where('following_id', $viewer->id)->where('status', $status)
                        ->whereColumn('follower_id', self::ACTOR)->toBase()));
            }
            $events->orWhere(fn (Builder $event) => $event->where('notifications.type', UserNotifications::APPROVAL)
                ->whereExists((clone $edge)->accepted()->where('follower_id', $viewer->id)
                    ->whereColumn('following_id', self::ACTOR)->toBase()));
        });
    }

    private function trackerFollows(Builder $query, User $viewer): void
    {
        $edges = DB::table('tracker_follows')->select('tracker_id')->whereColumn('user_id', self::ACTOR);
        $trackers = Tracker::notArchived()->where('trackers.user_id', $viewer->id)->shared()
            ->whereIn('trackers.type', ['journey', 'habit'])->whereIn('trackers.id', $edges)
            ->whereNotIn('trackers.id', $this->restrictions->restrictedTargets('tracker'))->select('trackers.id');

        $query->where('notifications.type', UserNotifications::TRACKER_FOLLOW)
            ->whereIn(self::ACTOR, $this->audience->adults(User::query(), $viewer)->select('users.id'))
            ->whereIn('notifications.data->tracker_id', $trackers);
    }

    private function postInteractions(Builder $query, User $viewer): void
    {
        $posts = $this->posts->publishedFor($viewer)->whereColumn('posts.id', 'notifications.data->post_id')
            ->whereNotExists(function (QueryBuilder $blocks) {
                $blocks->from('blocks')->selectRaw('1')
                    ->where(fn (QueryBuilder $outgoing) => $outgoing->whereColumn('blocker_id', 'posts.user_id')->whereColumn('blocked_id', self::ACTOR))
                    ->orWhere(fn (QueryBuilder $incoming) => $incoming->whereColumn('blocked_id', 'posts.user_id')->whereColumn('blocker_id', self::ACTOR));
            })->where(fn (Builder $access) => $access->where('posts.visibility', 'public')
                ->orWhereColumn('posts.user_id', self::ACTOR)
                ->orWhereExists(UserFollow::accepted()->whereColumn('follower_id', self::ACTOR)
                    ->whereColumn('following_id', 'posts.user_id')->toBase()))
            ->where(fn (Builder $target) => $this->postTarget($target, $viewer));

        $query->whereIn(self::ACTOR, $this->audience->visibleAuthors(User::query(), $viewer)->select('users.id'))
            ->whereExists($posts->toBase());
    }

    private function postTarget(Builder $target, User $viewer): void
    {
        $reactions = DB::table('reactions')->whereColumn('post_id', 'posts.id')->whereColumn('user_id', self::ACTOR);
        $comments = Comment::query()->whereColumn('comments.id', 'notifications.data->comment_id')
            ->whereColumn('comments.post_id', 'posts.id')->whereColumn('comments.user_id', self::ACTOR)
            ->whereNotNull('comments.content')->whereNotIn('comments.id', $this->restrictions->restrictedTargets('comment'));

        $target->where(fn (Builder $reaction) => $reaction->where('notifications.type', UserNotifications::REACTION)
            ->where('posts.user_id', $viewer->id)->whereExists($reactions))
            ->orWhere(fn (Builder $comment) => $comment->where('notifications.type', UserNotifications::COMMENT)
                ->where('posts.user_id', $viewer->id)->whereExists((clone $comments)->rootComments()->toBase()));

        if ($viewer->isAdult() && $this->relationships->eligible($viewer)) {
            $roots = Comment::query()->rootComments()->where('comments.user_id', $viewer->id)
                ->whereNotNull('comments.content')->whereNotIn('comments.id', $this->restrictions->restrictedTargets('comment'))
                ->whereColumn('comments.post_id', 'posts.id')->select('comments.id');
            $target->orWhere(fn (Builder $reply) => $reply->where('notifications.type', UserNotifications::REPLY)
                ->whereExists($comments->whereIn('comments.parent_id', $roots)->toBase()));
        }
    }
}
