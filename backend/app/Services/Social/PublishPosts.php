<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Media\PostMedia;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Policies\PostPolicy;
use App\Services\Account\AccountAccess;
use App\Services\Admin\ModerationContentAccess;
use App\Services\Tracking\JourneyEntryMedia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class PublishPosts
{
    public function __construct(private PostPolicy $policy, private PostSources $sources, private JourneyEntryMedia $media) {}

    public function save(User $actor, array $data, ?int $postId = null, ?int $entryId = null): Post
    {
        $uploads = [];
        foreach ($data['files'] ?? [] as $index => $file) {
            $uploads[] = $this->media->prepare($file, $index);
        }
        $written = [];
        try {
            [$post, $orphans] = DB::transaction(function () use ($actor, $data, $postId, $entryId, $uploads, &$written) {
                $owner = $this->lockOwner($actor);
                $visibility = $data['visibility'];
                abort_unless(in_array($visibility, $this->policy->audiences($owner), true), 403);
                if ($postId !== null) {
                    $post = $this->lockPost($owner, $postId);
                    abort_unless(hash_equals($this->version($post), $data['version']), 409);
                    $entryId = $post->entry_id;
                    if ($entryId !== null && $visibility !== 'private') {
                        $this->sources->ownedShared($entryId, $owner);
                    }
                } else {
                    $requestId = strtolower($data['request_id']);
                    $fingerprint = hash('sha256', json_encode([$entryId, $visibility, $data['content'] ?? null,
                        $data['link'] ?? null, array_column($uploads, 'checksum')], JSON_THROW_ON_ERROR));
                    $existing = $owner->posts()->where('client_request_id', $requestId)->first();
                    if ($existing) {
                        abort_if($existing->status === 'removed' || ! hash_equals((string) $existing->request_fingerprint, $fingerprint), 409);

                        return [$existing, []];
                    }
                    if ($entryId !== null) {
                        $this->sources->ownedShared($entryId, $owner, lock: true);
                        abort_if(Post::where('entry_id', $entryId)->exists(), 409);
                    }
                    $post = (new Post)->forceFill(['user_id' => $owner->id, 'entry_id' => $entryId,
                        'client_request_id' => $requestId, 'request_fingerprint' => $fingerprint]);
                }

                $content = $data['content'] ?? null;
                $link = $data['link'] ?? null;
                $remove = $data['remove_attachments'] ?? [];
                $attachments = $post->exists ? $post->attachments()->get() : collect();
                if (($entryId !== null && ($uploads !== [] || $link || $remove !== []))
                    || count($remove) !== $attachments->whereIn('id', $remove)->count()) {
                    throw ValidationException::withMessages(['files' => __('Choose attachments belonging to this standalone post.')]);
                }
                $remaining = $attachments->whereNotIn('id', $remove);
                if ($entryId === null && blank($content) && ! $link && $uploads === [] && $remaining->isEmpty()) {
                    throw ValidationException::withMessages(['content' => __('Add text, a link, or an attachment.')]);
                }
                if ($remaining->whereNotNull('media_asset_id')->count() + count($uploads) > 4
                    || ($link && $remaining->whereNotNull('external_url')->isNotEmpty())) {
                    throw ValidationException::withMessages(['files' => __('Use up to four files and one link.')]);
                }

                $public = $visibility !== 'private';
                $post->forceFill([
                    'content' => $content, 'status' => $public ? 'published' : 'unpublished', 'visibility' => $visibility,
                    'published_at' => $public && ! $post->isPublished() ? now() : $post->published_at,
                    'unpublished_at' => $public ? null : ($post->isPublished() ? now() : $post->unpublished_at),
                ])->save();
                $orphans = $attachments->whereIn('id', $remove)->pluck('media_asset_id')->filter()->all();
                if ($remove !== []) {
                    $post->attachments()->whereIn('id', $remove)->delete();
                }
                $position = (int) $remaining->max('sort_order');
                foreach ($uploads as $upload) {
                    $asset = $this->media->storePostAsset($owner->id, $upload, $written);
                    $post->attachments()->save((new PostMedia)->forceFill(['media_asset_id' => $asset->id, 'sort_order' => ++$position]));
                }
                if ($link) {
                    $post->attachments()->save((new PostMedia)->forceFill(['external_url' => $link, 'sort_order' => ++$position]));
                }

                return [$post, $orphans];
            });
        } catch (Throwable $failure) {
            Storage::disk('local')->delete($written);
            throw $failure;
        }

        foreach ($orphans as $asset) {
            $this->media->removeOrphanPostAsset($asset, $actor->id);
        }

        return $post;
    }

    public function remove(User $actor, int $postId): void
    {
        DB::transaction(function () use ($actor, $postId) {
            $post = $this->lockPost($this->lockOwner($actor), $postId);
            $post->forceFill(['status' => 'removed', 'unpublished_at' => now()])->save();
        });
    }

    public function version(Post $post): string
    {
        return hash('sha256', json_encode([$post->content, $post->status, $post->visibility,
            $post->updated_at, $post->attachments()->pluck('id')->all()], JSON_THROW_ON_ERROR));
    }

    private function lockOwner(User $actor): User
    {
        $owner = User::lockForUpdate()->findOrFail($actor->id);
        abort_unless(app(AccountAccess::class)->permits($owner, $actor->auth_version), 404);

        return $owner;
    }

    private function lockPost(User $owner, int $postId): Post
    {
        // Match the moderation lock order: author, source tracker, source entry, post.
        $candidate = $owner->posts()->findOrFail($postId);
        if ($candidate->entry_id !== null) {
            $entry = Entry::withTrashed()->findOrFail($candidate->entry_id);
            Tracker::where('user_id', $owner->id)->lockForUpdate()->findOrFail($entry->tracker_id);
            Entry::withTrashed()->lockForUpdate()->findOrFail($entry->id);
        }
        $post = $owner->posts()->whereIn('status', ['published', 'unpublished'])->lockForUpdate()->findOrFail($postId);
        $moderation = app(ModerationContentAccess::class);
        abort_if($moderation->directlyRestricted($post) || ($post->entry_id !== null && $moderation->restricted($entry)), 404);

        return $post;
    }
}
