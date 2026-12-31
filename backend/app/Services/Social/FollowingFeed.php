<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Policies\SocialRelationshipPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

class FollowingFeed
{
    public function __construct(
        private PostAccess $posts,
        private SocialAudience $audience,
        private SocialRelationshipPolicy $relationships,
    ) {}

    public function paginate(User $viewer, ?Cursor $cursor = null, int $perPage = 20, string $search = ''): CursorPaginator
    {
        $followedAuthors = $this->audience->acceptedFollowing($viewer);

        return $this->posts->publishedFor($viewer, $search)
            ->where('posts.user_id', '<>', $viewer->id)
            ->where(function (Builder $feed) use ($viewer, $followedAuthors) {
                $feed->whereIn('posts.user_id', $followedAuthors);

                if ($viewer->isAdult() && $this->relationships->eligible($viewer)) {
                    $followedTrackers = $viewer->followedTrackers()->getQuery()->select('trackers.id');
                    $feed->orWhereHas('entry', fn (Builder $entry) => $entry->whereIn('entries.tracker_id', $followedTrackers));
                }
            })
            ->with(['author', 'attachments.mediaAsset'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->cursorPaginate($perPage, cursor: $cursor);
    }
}
