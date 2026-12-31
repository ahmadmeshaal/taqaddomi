<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Policies\PostInteractionPolicy;
use App\Services\Account\UserNotifications;
use Illuminate\Support\Facades\DB;

class PostInteractions
{
    public const REACTIONS = ['cheer', 'applaud', 'love', 'idea', 'sad'];

    public function __construct(
        private PostInteractionLocks $locks,
        private PostInteractionPolicy $policy,
        private UserNotifications $notifications,
    ) {}

    public function comment(User $viewer, int $post, string $content, ?int $root = null): void
    {
        $this->locks->run($viewer, $post, $root, function (User $actor, Post $record, ?Comment $parent) use ($content) {
            abort_unless($this->policy->canParticipate($actor), 403);
            abort_if($parent && $parent->parent_id !== null, 404);
            $comment = Comment::forceCreate(['post_id' => $record->id, 'user_id' => $actor->id, 'parent_id' => $parent?->id, 'content' => $content]);
            $this->notifications->postInteraction($actor, $record, $comment, $parent);
        });
    }

    public function changeComment(User $viewer, int $post, int $comment, ?string $content): void
    {
        $this->locks->run($viewer, $post, $comment, function (User $actor, Post $record, Comment $target) use ($content) {
            abort_unless($target->user_id === $actor->id, 404);
            if ($content === null) {
                $target->delete();
            } else {
                abort_unless($this->policy->canParticipate($actor), 403);
                $target->update(['content' => $content]);
            }
        });
    }

    public function react(User $viewer, int $post, ?string $type): void
    {
        $this->locks->run($viewer, $post, null, function (User $actor, Post $record) use ($type) {
            abort_unless($this->policy->canParticipate($actor), 403);
            $key = ['user_id' => $actor->id, 'post_id' => $record->id];
            if ($type === null) {
                DB::table('reactions')->where($key)->delete();

                return;
            }
            abort_unless(in_array($type, self::REACTIONS, true), 422);
            $newReaction = ! DB::table('reactions')->where($key)->exists();
            DB::table('reactions')->upsert([$key + ['type' => $type, 'created_at' => now(), 'updated_at' => now()]],
                ['user_id', 'post_id'], ['type', 'updated_at']);
            if ($newReaction) {
                $this->notifications->postInteraction($actor, $record);
            }
        });
    }

    public function save(User $viewer, int $post, bool $save): void
    {
        $this->locks->run($viewer, $post, null, function (User $actor, Post $record) use ($save) {
            abort_unless($this->policy->canSaveOrReport($actor), 403);
            $key = ['user_id' => $actor->id, 'post_id' => $record->id];
            if ($save) {
                DB::table('saved_posts')->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('saved_posts')->where($key)->delete();
            }
        });
    }
}
