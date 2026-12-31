<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;

class DiscoverFeed
{
    public function __construct(private PostAccess $posts, private SocialAudience $audience) {}

    public function paginate(User $viewer, CarbonImmutable $rankedAt, ?Cursor $cursor = null, int $perPage = 20, string $search = ''): CursorPaginator
    {
        $categories = $viewer->interests()->getQuery()->select('categories.id');
        $interestScore = Entry::query()->selectRaw('6')->whereColumn('entries.id', 'posts.entry_id')
            ->whereHas('tracker', fn (Builder $tracker) => $tracker->whereIn('trackers.category_id', $categories));

        $eligible = $this->posts->publishedFor($viewer, $search)
            ->where('posts.visibility', 'public')
            ->where('posts.user_id', '<>', $viewer->id)
            ->where('posts.published_at', '<=', $rankedAt)
            ->select('posts.*')
            ->selectRaw('CASE WHEN posts.published_at >= ? THEN 12 WHEN posts.published_at >= ? THEN 5 ELSE 0 END AS recency_score',
                [$rankedAt->subDays(2), $rankedAt->subWeek()])
            ->addSelect(['interest_score' => $interestScore, 'engagement_score' => $this->reactionScore($viewer, $rankedAt)]);

        $ranked = DB::query()->fromSub($eligible, 'eligible_posts')->select('eligible_posts.*')
            ->selectRaw('recency_score + COALESCE(interest_score, 0) + engagement_score AS discovery_score');

        return Post::query()->fromSub($ranked, 'posts')
            ->withCasts(['discovery_score' => 'integer'])
            ->with(['author', 'attachments.mediaAsset'])
            ->orderByDesc('discovery_score')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->cursorPaginate($perPage, cursor: $cursor)
            ->appends(['feed' => 'explore', 'ranked_at' => $rankedAt->timestamp]);
    }

    private function reactionScore(User $viewer, CarbonImmutable $rankedAt): QueryBuilder
    {
        $publicReactors = $this->audience->adults(User::query(), $viewer)->publicAccounts()->select('users.id');

        return DB::table('reactions')->selectRaw('CASE WHEN COUNT(*) > 10 THEN 10 ELSE COUNT(*) END')
            ->whereColumn('reactions.post_id', 'posts.id')
            ->whereColumn('reactions.user_id', '<>', 'posts.user_id')
            ->where('reactions.created_at', '<=', $rankedAt)
            ->whereIn('reactions.type', PostInteractions::REACTIONS)
            ->whereIn('reactions.user_id', $publicReactors)
            ->whereNotExists(function (QueryBuilder $blocks) {
                $blocks->selectRaw('1')->from('blocks')
                    ->where(fn (QueryBuilder $outgoing) => $outgoing->whereColumn('blocks.blocker_id', 'posts.user_id')
                        ->whereColumn('blocks.blocked_id', 'reactions.user_id'))
                    ->orWhere(fn (QueryBuilder $incoming) => $incoming->whereColumn('blocks.blocker_id', 'reactions.user_id')
                        ->whereColumn('blocks.blocked_id', 'posts.user_id'));
            });
    }
}
