<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Social\Post;
use App\Services\Social\DiscoverFeed;
use App\Services\Social\FollowingFeed;
use App\Services\Social\PostPresentation;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\Cursor;

class CommunityFeedController extends Controller
{
    private const SEARCH_LIMIT = 150;

    public function __invoke(Request $request, FollowingFeed $following, DiscoverFeed $discover, PostPresentation $presentation): Response
    {
        $viewer = $request->user('web');
        $search = $request->query('q') ?? '';
        $validSearch = is_string($search) && mb_check_encoding($search, 'UTF-8') && mb_strlen($search, 'UTF-8') <= self::SEARCH_LIMIT;
        $search = $validSearch ? trim($search) : '';
        $encoded = $request->query('cursor');
        $explore = $request->query('feed', $encoded === null ? 'explore' : 'following') !== 'following';
        $cursor = $this->cursor($encoded, $explore);
        $now = CarbonImmutable::now();
        $rankedAt = $now;
        if ($explore && $encoded !== null) {
            $timestamp = filter_var($request->query('ranked_at'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => $now->subDay()->timestamp, 'max_range' => $now->timestamp],
            ]);
            $rankedAt = $timestamp === false ? null : CarbonImmutable::createFromTimestamp($timestamp, $now->getTimezone());
        }

        $posts = collect();
        $nextPage = null;
        $status = 200;

        if (! $validSearch) {
            $status = 422;
        } elseif (($encoded !== null && $cursor === null) || $rankedAt === null) {
            $status = 400;
        } else {
            try {
                $page = $explore
                    ? $discover->paginate($viewer, $rankedAt, $cursor, search: $search)
                    : $following->paginate($viewer, $cursor, search: $search)->appends(['feed' => 'following']);
                if ($search !== '') {
                    $page->appends(['q' => $search]);
                }
                $posts = $page->getCollection()->map(fn (Post $post) => $presentation->card($post, $viewer));
                $nextPage = $page->nextPageUrl();
            } catch (QueryException $exception) {
                report($exception);
                $status = 503;
            }
        }

        return response()->view('user.posts.community-feed', compact('posts', 'nextPage', 'status', 'explore', 'search')
            + ['searchLimit' => self::SEARCH_LIMIT], $status)
            ->header('Cache-Control', 'private, no-store');
    }

    private function cursor(mixed $encoded, bool $explore): ?Cursor
    {
        if (! is_string($encoded) || strlen($encoded) > 512) {
            return null;
        }

        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);
        $position = $decoded === false ? null : json_decode($decoded, true);
        if (! is_array($position)
            || ! is_string($position['published_at'] ?? null)
            || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $position['published_at'])
            || ! is_int($position['id'] ?? null)
            || $position['id'] < 1
            || ! is_bool($position['_pointsToNextItems'] ?? null)) {
            return null;
        }

        $keys = ['published_at' => $position['published_at'], 'id' => $position['id']];
        if ($explore) {
            $score = $position['discovery_score'] ?? null;
            if (! is_int($score) || $score < 0) {
                return null;
            }
            $keys['discovery_score'] = $score;
        } elseif (array_key_exists('discovery_score', $position)) {
            return null;
        }

        return new Cursor($keys, $position['_pointsToNextItems']);
    }
}
