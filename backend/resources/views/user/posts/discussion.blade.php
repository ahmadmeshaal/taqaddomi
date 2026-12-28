<section class="community-post post-comments" id="comments" aria-labelledby="post-discussion-title">
    <h2 id="post-discussion-title">{{ $thread ? ($ar ? 'الردود' : 'Replies') : ($ar ? 'التعليقات' : 'Comments') }}</h2>
    @if(session('post_report_submitted'))
        <p class="profile-feedback" role="status">{{ $ar ? 'تم إرسال البلاغ للمراجعة.' : 'Your report was submitted for review.' }}</p>
    @endif
    @if($thread)
        <p><a href="{{ route('pages.posts.show', $post['id']) }}#comments">{{ $ar ? 'كل التعليقات' : 'All comments' }}</a></p>
        <x-user.post-comment :comment="$thread" :post="$post['id']" :reporting="$reportingEnabled" :show-replies="false" />
    @endif
    <div class="post-comment-list">
        @forelse($comments as $comment)
            <x-user.post-comment :comment="$comment" :post="$post['id']" :reporting="$reportingEnabled" />
        @empty
            <p class="people-empty">{{ $thread ? ($ar ? 'لا توجد ردود لعرضها.' : 'No replies to show.') : ($ar ? 'لا توجد تعليقات لعرضها.' : 'No comments to show.') }}</p>
        @endforelse
    </div>
    <x-user.social-pagination :pages="$comments->fragment('comments')" />
    @if($post['engagement']['canParticipate'] && ! ($thread['removed'] ?? false))
        <form method="post" action="{{ $thread ? route('pages.posts.comments.reply', ['post' => $post['id'], 'root' => $thread['id']]) : route('pages.posts.comments.create', $post['id']) }}" class="post-comment-form">
            @csrf
            <label>{{ $thread ? ($ar ? 'ردّك' : 'Your reply') : ($ar ? 'تعليقك' : 'Your comment') }}
                <textarea name="content" required maxlength="4000" rows="2" dir="auto">{{ old('content') }}</textarea>
            </label>
            @if(auth('web')->user()->account_visibility === 'private')
                <p class="post-date">{{ $ar ? 'يمكن لمتابعيك المقبولين رؤية تعليقك إذا كان بإمكانهم عرض المنشور.' : 'Your accepted followers can see your comment if they can view the post.' }}</p>
            @endif
            <button class="btn-tactile-green" type="submit">{{ $ar ? 'إرسال' : 'Post' }}</button>
        </form>
    @endif
    @if($reportingEnabled)
        <x-user.post-report :action="route('pages.posts.report', $post['id'])" />
    @endif
</section>
