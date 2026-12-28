<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Social\Post;
use App\Services\Account\UserProfiles;
use App\Services\Tracking\JourneyEntryMedia;

class PostPresentation
{
    public function __construct(private PostSources $sources, private JourneyEntryMedia $media, private UserProfiles $profiles,
        private PostEngagement $engagement) {}

    public function card(Post $post, ?User $viewer = null, bool $interactions = true): array
    {
        $source = $post->entry_id && $this->profiles->publiclyVisible($post->author)
            ? $this->sources->sharedEntries($post->user_id)->with(['tracker', 'attachments.mediaAsset'])->find($post->entry_id) : null;
        $attachments = [];
        foreach ($source ? $source->attachments : ($post->isStandalone() ? $post->attachments : []) as $attachment) {
            $asset = $attachment->mediaAsset;
            if ($attachment->external_url && filter_var($attachment->external_url, FILTER_VALIDATE_URL)
                && in_array(strtolower((string) parse_url($attachment->external_url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                $attachments[] = ['id' => $attachment->id, 'url' => $attachment->external_url, 'kind' => 'link'];
            } elseif ($asset && ($source ? $this->media->deliverable($asset, $post->user_id) : $this->media->postDeliverable($asset, $post->user_id))) {
                $attachments[] = ['id' => $attachment->id, 'kind' => str_starts_with($asset->mime_type, 'video/') ? 'video' : 'image',
                    'url' => $source ? route('user.trackers.entries.media', ['id' => $source->tracker_id, 'entry' => $source->id,
                        'attachment' => $attachment->id, 'audience' => 'public'])
                        : route('pages.posts.media', ['post' => $post->id, 'attachment' => $attachment->id])];
            }
        }

        return ['id' => $post->id, 'author' => $post->author->full_name, 'username' => $post->author->username,
            'content' => $post->content, 'date' => $post->published_at ?? $post->created_at, 'visibility' => $post->visibility,
            'published' => $post->isPublished(), 'linked' => $post->isEntryLinked(), 'attachments' => $attachments,
            'engagement' => $interactions ? $this->engagement->summary($post, $viewer) : null,
            'source' => $source ? ['tracker' => $source->tracker->title, 'url' => route('pages.public-tracker', $source->tracker_id),
                'title' => $source->title, 'content' => $source->content] : null];
    }
}
