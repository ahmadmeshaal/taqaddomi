<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\PostCommentRequest;
use App\Http\Requests\User\PostReactionRequest;
use App\Http\Requests\User\PostReportRequest;
use App\Services\Social\PostAccess;
use App\Services\Social\PostInteractions;
use App\Services\Social\PostPresentation;
use App\Services\Social\SubmitPostReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PostInteractionController extends Controller
{
    public function saved(Request $request, PostAccess $access, PostPresentation $presentation)
    {
        $viewer = $request->user('web');
        $posts = $access->publishedFor($viewer)->join('saved_posts', 'posts.id', '=', 'saved_posts.post_id')
            ->where('saved_posts.user_id', $viewer->id)->with(['author', 'attachments.mediaAsset'])
            ->orderByDesc('saved_posts.created_at')->orderByDesc('posts.id')->paginate(8, ['posts.*'])
            ->through(fn ($post) => $presentation->card($post, $viewer));

        return view('user.posts.saved', compact('posts'));
    }

    public function comment(PostCommentRequest $request, PostInteractions $interactions, int $post, ?int $root = null): RedirectResponse
    {
        $interactions->comment($request->user('web'), $post, $request->validated('content'), $root);

        return $root === null ? $this->comments($post) : to_route('pages.posts.replies', ['post' => $post, 'root' => $root]);
    }

    public function editComment(PostCommentRequest $request, PostInteractions $interactions, int $post, int $comment): RedirectResponse
    {
        $interactions->changeComment($request->user('web'), $post, $comment, $request->validated('content'));

        return $this->comments($post);
    }

    public function removeComment(Request $request, PostInteractions $interactions, int $post, int $comment): RedirectResponse
    {
        $interactions->changeComment($request->user('web'), $post, $comment, null);

        return $this->comments($post);
    }

    public function react(PostReactionRequest $request, PostInteractions $interactions, int $post): RedirectResponse
    {
        $interactions->react($request->user('web'), $post, $request->validated('type'));

        return to_route('pages.posts.show', $post);
    }

    public function unreact(Request $request, PostInteractions $interactions, int $post): RedirectResponse
    {
        $interactions->react($request->user('web'), $post, null);

        return to_route('pages.posts.show', $post);
    }

    public function save(Request $request, PostInteractions $interactions, int $post): RedirectResponse
    {
        $interactions->save($request->user('web'), $post, ! $request->isMethod('DELETE'));

        return to_route('pages.posts.show', $post);
    }

    public function report(PostReportRequest $request, SubmitPostReport $reports, int $post, ?int $comment = null): RedirectResponse
    {
        $reports->submit($request->user('web'), $post, $comment, $request->validated());

        return $this->comments($post)->with('post_report_submitted', true);
    }

    private function comments(int $post): RedirectResponse
    {
        return redirect()->to(route('pages.posts.show', $post).'#comments');
    }
}
