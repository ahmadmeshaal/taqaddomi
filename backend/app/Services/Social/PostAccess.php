<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Social\Post;
use App\Policies\PostPolicy;
use App\Services\Account\UserProfiles;
use App\Services\Tracking\JourneyEntryAccess;
use Illuminate\Database\Eloquent\Builder;

class PostAccess
{
    public function __construct(
        private PostPolicy $policy,
        private PostSources $sources,
        private JourneyEntryAccess $entries,
        private UserProfiles $profiles,
    ) {}

    public function forAuthor(User $author, ?User $viewer): Builder
    {
        $audiences = $this->policy->readableAudiences($author, $viewer);
        $query = Post::where('user_id', $author->id)->whereNotIn('posts.id', $this->entries->restrictedTargets('post'));
        if ($audiences !== [] && $author->id === $viewer?->id) {
            return $query->whereIn('status', ['published', 'unpublished'])
                ->whereDoesntHave('entry', fn (Builder $entries) => $entries->withTrashed()->where(function (Builder $restricted) {
                    $restricted->whereIn('entries.id', $this->entries->restrictedEntries())
                        ->orWhereIn('tracker_id', $this->entries->restrictedTargets('tracker'));
                }));
        }

        return $query->published()->whereIn('visibility', $audiences)
            ->where('published_at', '<=', now())->whereNull('unpublished_at')
            ->where(function (Builder $candidates) use ($author) {
                $candidates->whereNull('entry_id');
                if ($this->profiles->publiclyVisible($author)) {
                    $candidates->orWhereIn('entry_id', $this->sources->sharedEntries($author->id)->select('entries.id'));
                }
            });
    }

    public function find(int $id, ?User $viewer): Post
    {
        $candidate = Post::with('author')->findOrFail($id);

        return $this->forAuthor($candidate->author, $viewer)
            ->with(['attachments.mediaAsset'])->findOrFail($id)->setRelation('author', $candidate->author);
    }
}
