<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Account\AccountAccess;
use Closure;
use Illuminate\Support\Facades\DB;

class PostInteractionLocks
{
    public function run(User $viewer, int $postId, ?int $commentId, Closure $operation): mixed
    {
        // Read identifiers before starting the transaction so authorization uses a fresh snapshot after the locks.
        $post = Post::findOrFail($postId);
        $comment = $commentId ? Comment::where('post_id', $postId)->findOrFail($commentId) : null;
        $root = $comment?->parent_id ? Comment::withTrashed()->where('post_id', $postId)->rootComments()->findOrFail($comment->parent_id) : null;
        $entry = $post->entry_id ? Entry::findOrFail($post->entry_id) : null;
        $users = array_values(array_unique(array_filter([$viewer->id, $post->user_id, $comment?->user_id, $root?->user_id])));

        return DB::transaction(function () use ($viewer, $post, $entry, $comment, $root, $users, $operation) {
            // Match the existing order: accounts, source tracker and entry, post, root, then reply.
            $locked = User::whereKey($users)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $locked->get($viewer->id);
            abort_unless($actor && app(AccountAccess::class)->permits($actor, $viewer->auth_version), 403);
            if ($entry) {
                Tracker::where('user_id', $post->user_id)->lockForUpdate()->findOrFail($entry->tracker_id);
                Entry::where('tracker_id', $entry->tracker_id)->lockForUpdate()->findOrFail($entry->id);
            }
            Post::where('user_id', $post->user_id)->where('entry_id', $post->entry_id)->lockForUpdate()->findOrFail($post->id);
            if ($root) {
                Comment::withTrashed()->where('post_id', $post->id)->where('user_id', $root->user_id)->rootComments()->lockForUpdate()->findOrFail($root->id);
            }
            if ($comment) {
                Comment::where('post_id', $post->id)->where('user_id', $comment->user_id)
                    ->where('parent_id', $comment->parent_id)->lockForUpdate()->findOrFail($comment->id);
            }

            $record = app(PostAccess::class)->publishedFor($actor)->findOrFail($post->id);
            $target = $comment ? app(PostThreads::class)->comments($record, $actor)->findOrFail($comment->id) : null;

            return $operation($actor, $record, $target);
        }, 5);
    }
}
