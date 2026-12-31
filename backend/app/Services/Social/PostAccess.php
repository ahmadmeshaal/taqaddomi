<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Social\Post;
use App\Policies\PostPolicy;
use App\Services\Account\AccountAccess;
use App\Services\Tracking\JourneyEntryAccess;
use Illuminate\Database\Eloquent\Builder;

class PostAccess
{
    public function __construct(
        private PostPolicy $policy,
        private PostSources $sources,
        private JourneyEntryAccess $entries,
        private SocialAudience $audience,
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

        return $this->publishedFor($viewer)->where('posts.user_id', $author->id)->whereIn('posts.visibility', $audiences);
    }

    /** Distributed posts only, including when the viewer is their author. */
    public function publishedFor(?User $viewer, string $search = ''): Builder
    {
        $following = $this->audience->acceptedFollowing($viewer);
        $query = Post::published()->where('published_at', '<=', now())->whereNull('unpublished_at')
            ->whereNotIn('posts.id', $this->entries->restrictedTargets('post'))
            ->whereHas('author', fn (Builder $author) => $this->audience->adults($author, $viewer))
            ->where(function (Builder $visibility) use ($viewer, $following) {
                $visibility->where(fn (Builder $public) => $public->where('posts.visibility', 'public')
                    ->whereHas('author', fn (Builder $a) => $a->publicAccounts()));
                $visibility->orWhere(function (Builder $followers) use ($viewer, $following) {
                    $followers->where('posts.visibility', 'followers')->where(function (Builder $eligible) use ($viewer, $following) {
                        $eligible->whereIn('posts.user_id', $following);
                        if ($viewer) {
                            $eligible->orWhere('posts.user_id', $viewer->id);
                        }
                    });
                });
            })
            ->where(fn (Builder $source) => $source->whereNull('entry_id')
                ->orWhere(fn (Builder $linked) => $linked->whereIn('posts.entry_id', $this->sources->sharedEntries()->select('entries.id'))
                    ->whereHas('author', fn (Builder $a) => $a->publicAccounts())));

        if ($search !== '') {
            $term = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $pattern = '%'.$term.'%';
            $usernamePattern = $search !== '@' && str_starts_with($search, '@') ? '%'.substr($term, 1).'%' : $pattern;

            $query->where(fn (Builder $matches) => $matches
                ->whereRaw("posts.content LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('author', fn (Builder $author) => $author->where(fn (Builder $identity) => $identity
                    ->whereRaw("users.full_name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("users.username LIKE ? ESCAPE '!'", [$usernamePattern]))));
        }

        return $viewer && ! app(AccountAccess::class)->permits($viewer) ? $query->whereRaw('1 = 0') : $query;
    }

    public function find(int $id, ?User $viewer): Post
    {
        $candidate = Post::with('author')->findOrFail($id);

        return $this->forAuthor($candidate->author, $viewer)
            ->with(['attachments.mediaAsset'])->findOrFail($id)->setRelation('author', $candidate->author);
    }
}
