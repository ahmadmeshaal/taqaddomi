<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Social\Post;
use App\Policies\PostInteractionPolicy;
use Illuminate\Support\Facades\DB;

class PostEngagement
{
    public function __construct(
        private PostAccess $access,
        private SocialAudience $audience,
        private PostThreads $threads,
        private PostInteractionPolicy $policy,
    ) {}

    public function summary(Post $post, ?User $viewer): ?array
    {
        if (! $post->isPublished() || ! $this->access->publishedFor($viewer)->whereKey($post->id)->exists()) {
            return null;
        }

        $reactors = $this->audience->visibleContributors(User::query(), $post, $viewer)->select('users.id');
        $groups = DB::table('reactions')->where('post_id', $post->id)->whereIn('user_id', $reactors)
            ->whereIn('type', PostInteractions::REACTIONS)->groupBy('type')
            ->selectRaw('type, COUNT(*) as total, MAX(CASE WHEN user_id = ? THEN 1 ELSE 0 END) as selected', [$viewer?->id])->get()->keyBy('type');
        $maySave = $this->policy->canSaveOrReport($viewer);

        return [
            'counts' => $groups->map(fn ($row) => (int) $row->total)->all(),
            'selected' => $groups->first(fn ($row) => (bool) $row->selected)?->type,
            'comments' => $this->threads->comments($post, $viewer)->count(),
            'canParticipate' => $this->policy->canParticipate($viewer),
            'canSave' => $maySave,
            'saved' => $maySave && DB::table('saved_posts')->where(['post_id' => $post->id, 'user_id' => $viewer->id])->exists(),
        ];
    }
}
