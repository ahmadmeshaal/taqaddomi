<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Social\Post;
use App\Services\Social\FollowingFeed;
use App\Services\Social\PostPresentation;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\Cursor;

class CommunityFeedController extends Controller
{
    public function __invoke(Request $request, FollowingFeed $feed, PostPresentation $presentation): Response
    {
        $viewer = $request->user('web');
        $encoded = $request->query('cursor');
        $cursor = $this->cursor($encoded);
        $posts = collect();
        $nextPage = null;
        $status = 200;

        if ($encoded !== null && $cursor === null) {
            $status = 400;
        } else {
            try {
                $page = $feed->paginate($viewer, $cursor);
                $posts = $page->getCollection()->map(fn (Post $post) => $presentation->card($post, $viewer));
                $nextPage = $page->nextPageUrl();
            } catch (QueryException $exception) {
                report($exception);
                $status = 503;
            }
        }

        return response()->view('user.posts.following', compact('posts', 'nextPage', 'status'), $status)
            ->header('Cache-Control', 'private, no-store');
    }

    private function cursor(mixed $encoded): ?Cursor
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

        return new Cursor(['published_at' => $position['published_at'], 'id' => $position['id']], $position['_pointsToNextItems']);
    }
}
