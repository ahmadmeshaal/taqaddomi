<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use Illuminate\Support\Facades\DB;

class SocialManagementQueries
{
    public function publicAuthors()
    {
        $query = User::query()->select('id')->where('account_visibility', 'public')->where('account_status', 'active')
            ->whereNull('deactivated_at')->whereNull('deletion_requested_at')
            ->where('date_of_birth', '<=', today()->subYearsNoOverflow(18)->toDateString());
        $query->whereNotIn('id', ModerationAction::query()->where('target_type', 'user')
            ->whereIn('action_type', ['ban_account', 'suspend_account'])->whereNull('revoked_at')->effectiveAt(now())->select('target_id'));
        if (DB::getDriverName() === 'sqlite') {
            $query->whereRaw("date(date_of_birth, '+0 days') = substr(date_of_birth, 1, 10)");
        }

        return $query;
    }

    public function posts()
    {
        return Post::query()->select(['posts.id', 'posts.user_id', 'posts.entry_id', 'posts.status', 'posts.created_at', 'posts.published_at', 'posts.unpublished_at'])
            ->whereIn('user_id', $this->publicAuthors())->where('visibility', 'public')->where('status', 'published')->whereNotNull('published_at')
            ->where('published_at', '<=', now())->whereNull('unpublished_at')
            ->where(function ($q) {
                $q->whereNull('entry_id')->orWhereHas('entry', fn ($e) => $e->where('visibility', 'shared')
                    ->whereHas('tracker', fn ($t) => $t->where('visibility', 'shared')->whereColumn('trackers.user_id', 'posts.user_id')
                        ->whereIn('user_id', $this->publicAuthors())));
            });
    }

    public function comments()
    {
        $postIds = DB::query()->fromSub($this->annotate($this->posts(), false), 'eligible_posts')
            ->where('restriction_count', 0)->select('id');

        return Comment::query()->select(['comments.id', 'comments.user_id', 'comments.post_id', 'comments.parent_id', 'comments.deleted_at', 'comments.created_at'])
            ->whereIn('user_id', $this->publicAuthors())->whereIn('post_id', $postIds)
            ->where(fn ($branch) => $branch->whereNull('parent_id')->orWhereNotIn('parent_id', ModerationAction::query()->where('target_type', 'comment')
                ->where('action_type', ModerationContentAccess::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now())->select('target_id')))
            ->where(function ($q) {
                $q->whereNull('parent_id')->orWhereExists(function ($parent) {
                    $parent->selectRaw('1')->from('comments as root')->whereColumn('root.id', 'comments.parent_id')
                        ->whereColumn('root.post_id', 'comments.post_id')->whereNull('root.parent_id')
                        ->where(function ($visible) {
                            $visible->whereNotNull('root.deleted_at')->orWhereIn('root.user_id', $this->publicAuthors());
                        });
                });
            });
    }

    public function annotate($query, bool $comment)
    {
        $table = $comment ? 'comments' : 'posts';
        $postId = $comment ? 'comments.post_id' : 'posts.id';
        $postOwner = "(SELECT p.user_id FROM posts p WHERE p.id=$postId)";
        $entryId = "(SELECT p.entry_id FROM posts p WHERE p.id=$postId)";
        $trackerId = "(SELECT e.tracker_id FROM entries e WHERE e.id=$entryId)";
        $trackerOwner = "(SELECT t.user_id FROM trackers t WHERE t.id=$trackerId)";
        $parentOwner = $comment ? '(SELECT root.user_id FROM comments root WHERE root.id=comments.parent_id)' : 'NULL';
        $effective = DB::table('moderation_actions')->where('status', 'active')->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
        $direct = (clone $effective)->where('target_type', $comment ? 'comment' : 'post')->whereColumn('target_id', $table.'.id')
            ->where('action_type', ModerationContentAccess::RESTRICTION)->selectRaw('COUNT(*)');
        $effective->where(function ($q) use ($comment, $postId, $entryId, $trackerId, $trackerOwner, $postOwner, $parentOwner, $table) {
            $q->whereRaw("(target_type='user' AND action_type IN ('suspend_account','ban_account') AND target_id IN ($postOwner,$trackerOwner,$table.user_id,$parentOwner))")
                ->orWhereRaw("(action_type='restrict_distribution' AND ((target_type='post' AND target_id=$postId) OR (target_type='entry' AND target_id=$entryId) OR (target_type='tracker' AND target_id=$trackerId)))");
            if ($comment) {
                $q->orWhereRaw("(action_type='restrict_distribution' AND target_type='comment' AND target_id IN (comments.id,comments.parent_id))");
            }
        })->selectRaw('COUNT(*)');

        return $query->selectSub($direct, 'direct_restrictions_count')->selectSub($effective, 'restriction_count');
    }

    public function metadata($row): array
    {
        $comment = $row instanceof Comment;

        return ['id' => $row->id, 'content_access' => 'metadata_only', 'content' => null,
            'directly_restricted' => $row->direct_restrictions_count > 0,
            'effectively_restricted' => $row->restriction_count > 0, 'created_at' => $row->created_at,
        ] + ($comment ? ['post_id' => $row->post_id, 'comment_type' => $row->parent_id === null ? 'top_level' : 'reply']
            : ['post_type' => $row->entry_id === null ? 'standalone' : 'entry_linked', 'status' => $row->status]);
    }
}
