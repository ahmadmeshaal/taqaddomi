<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;

class SocialContentLocks
{
    // Caller holds the actor lock for mutations. Owners ascend, then source tracker/entry,
    // post, parent comment and target comment. Read and mutation paths share this order.
    public function lock(string $type, int $id): array
    {
        abort_unless(in_array($type, ['post', 'comment'], true), 404);
        $comment = $type === 'comment' ? Comment::withTrashed()->select(['id', 'user_id', 'post_id', 'parent_id', 'deleted_at'])->findOrFail($id) : null;
        $post = Post::query()->select(['id', 'user_id', 'entry_id', 'status', 'published_at', 'unpublished_at', 'created_at', 'updated_at'])->findOrFail($comment?->post_id ?? $id);
        $parent = $comment?->parent_id ? Comment::withTrashed()->select(['id', 'user_id', 'post_id', 'parent_id', 'deleted_at'])->find($comment->parent_id) : null;
        abort_if($comment && ! app(ModerationContentAccess::class)->validComment($comment), 404);
        $entry = $post->entry_id ? Entry::withTrashed()->select(['id', 'tracker_id', 'visibility'])->findOrFail($post->entry_id) : null;
        $tracker = $entry ? Tracker::query()->select(['id', 'user_id', 'visibility'])->findOrFail($entry->tracker_id) : null;
        $ownerIds = array_values(array_unique(array_filter([$post->user_id, $comment?->user_id, $parent?->user_id, $tracker?->user_id])));
        $owners = User::query()->whereIn('id', $ownerIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($tracker) {
            $lockedTracker = Tracker::query()->lockForUpdate()->findOrFail($tracker->id);
            abort_unless($lockedTracker->user_id === $tracker->user_id, 409);
            $lockedEntry = Entry::withTrashed()->lockForUpdate()->findOrFail($entry->id);
            abort_unless($lockedEntry->tracker_id === $tracker->id, 409);
        }
        $lockedPost = Post::query()->select(['id', 'user_id', 'entry_id', 'status', 'visibility', 'published_at', 'unpublished_at', 'created_at', 'updated_at'])->lockForUpdate()->findOrFail($post->id);
        abort_unless($lockedPost->user_id === $post->user_id && $lockedPost->entry_id === $post->entry_id, 409);
        if ($parent) {
            $lockedParent = Comment::withTrashed()->lockForUpdate()->findOrFail($parent->id);
            abort_unless($lockedParent->post_id === $post->id && $lockedParent->parent_id === null && $lockedParent->user_id === $parent->user_id, 409);
        }
        $target = $lockedPost;
        if ($comment) {
            $target = Comment::withTrashed()->select(['id', 'user_id', 'post_id', 'parent_id', 'deleted_at', 'created_at', 'updated_at'])->lockForUpdate()->findOrFail($id);
            abort_unless($target->post_id === $post->id && $target->parent_id === $comment->parent_id && $target->user_id === $comment->user_id, 409);
        }

        return [$target, $owners->get($target->user_id)];
    }
}
