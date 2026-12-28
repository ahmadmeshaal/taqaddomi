<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Services\Tracking\JourneyEntryAccess;
use Illuminate\Database\Eloquent\Builder;

class PostThreads
{
    public function __construct(private SocialAudience $audience, private JourneyEntryAccess $restrictions) {}

    public function comments(Post $post, ?User $viewer): Builder
    {
        return $this->visibleRows($post, $viewer)->whereNotNull('comments.content')
            ->where(fn (Builder $query) => $query->whereNull('parent_id')
                ->orWhereIn('parent_id', $this->eligibleRoots($post, $viewer)->select('comments.id')));
    }

    public function roots(Post $post, ?User $viewer): Builder
    {
        $replyParents = $this->comments($post, $viewer)->whereNotNull('parent_id')->select('parent_id');

        return $this->eligibleRoots($post, $viewer)->where(fn (Builder $roots) => $roots
            ->where(fn (Builder $live) => $live->whereNull('comments.deleted_at')->whereNotNull('comments.content'))
            ->orWhere(fn (Builder $removed) => $removed->whereNotNull('comments.deleted_at')->whereIn('comments.id', $replyParents)));
    }

    private function eligibleRoots(Post $post, ?User $viewer): Builder
    {
        return $this->visibleRows($post, $viewer)->withTrashed()->rootComments();
    }

    private function visibleRows(Post $post, ?User $viewer): Builder
    {
        return Comment::where('comments.post_id', $post->id)
            ->whereNotIn('comments.id', $this->restrictions->restrictedTargets('comment'))
            ->whereHas('author', fn (Builder $users) => $this->audience->visibleContributors($users, $post, $viewer));
    }

    public function card(Comment $comment, ?User $viewer): array
    {
        $base = ['id' => $comment->id, 'removed' => $comment->trashed(), 'root' => $comment->parent_id === null];
        if ($comment->trashed()) {
            return $base;
        }

        $author = $comment->author;

        return $base + ['content' => $comment->content,
            'author' => $author->isPrivate() ? '@'.$author->username : $author->full_name,
            'owned' => $viewer?->id === $comment->user_id, 'date' => $comment->created_at];
    }
}
