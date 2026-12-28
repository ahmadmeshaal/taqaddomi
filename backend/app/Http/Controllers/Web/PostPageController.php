<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\PostRequest;
use App\Models\Social\Post;
use App\Policies\PostPolicy;
use App\Services\Social\PostAccess;
use App\Services\Social\PostPresentation;
use App\Services\Social\PostSources;
use App\Services\Social\PublishPosts;
use App\Services\Tracking\JourneyEntryMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PostPageController extends Controller
{
    public function show(Request $request, int $post, PostAccess $access, PostPresentation $presentation)
    {
        $record = $access->find($post, $request->user('web'));

        return view('user.posts.show', ['post' => $presentation->card($record), 'owner' => $record->user_id === $request->user('web')?->id]);
    }

    public function compose(Request $request, PostPolicy $policy, PostSources $sources, ?int $entry = null)
    {
        $actor = $request->user('web');
        $source = $entry !== null ? $sources->ownedShared($entry, $actor) : null;
        if ($source && ($existing = Post::where('entry_id', $source->id)->first())) {
            abort_unless($existing->user_id === $actor->id && $existing->status !== 'removed', 404);

            return to_route('pages.posts.edit', $existing->id);
        }

        return view('user.posts.compose', ['post' => null, 'version' => null, 'source' => $source,
            'requestId' => (string) Str::uuid(), 'audiences' => $policy->audiences($actor)]);
    }

    public function edit(Request $request, int $post, PostAccess $access, PostPolicy $policy, PublishPosts $posts, PostPresentation $presentation)
    {
        $actor = $request->user('web');
        $record = $access->find($post, $actor);
        abort_unless($record->user_id === $actor->id, 404);
        $card = $presentation->card($record);

        return view('user.posts.compose', ['post' => $card, 'version' => $posts->version($record), 'source' => null,
            'requestId' => null, 'audiences' => $card['linked'] && ! $card['source'] ? ['private'] : $policy->audiences($actor)]);
    }

    public function store(PostRequest $request, PublishPosts $posts, ?int $entry = null)
    {
        return to_route('pages.posts.show', $posts->save($request->user('web'), $request->validated(), entryId: $entry)->id);
    }

    public function update(PostRequest $request, int $post, PublishPosts $posts)
    {
        return to_route('pages.posts.show', $posts->save($request->user('web'), $request->validated(), postId: $post)->id);
    }

    public function remove(Request $request, int $post, PublishPosts $posts)
    {
        $posts->remove($request->user('web'), $post);

        return to_route('pages.profile', ['tab' => 'posts']);
    }

    public function media(Request $request, int $post, int $attachment, PostAccess $access, JourneyEntryMedia $media)
    {
        $record = $access->find($post, $request->user('web'));
        abort_unless($record->isStandalone(), 404);
        $asset = $record->attachments->firstWhere('id', $attachment)?->mediaAsset;
        abort_unless($asset && $media->postDeliverable($asset, $record->user_id), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($asset->storage_path), 404);

        return response()->file($disk->path($asset->storage_path), [
            'Content-Type' => $asset->mime_type, 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
