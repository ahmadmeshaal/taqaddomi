@props(['comment', 'post', 'reporting' => false, 'showReplies' => true])
@php $ar = app()->isLocale('ar'); @endphp
<article class="post-comment" id="comment-{{ $comment['id'] }}">
    @if($comment['removed'])
        <p>{{ $ar ? 'أُزيل هذا التعليق.' : 'This comment was removed.' }}</p>
    @else
        <header class="post-comment-header"><strong dir="auto">{{ $comment['author'] }}</strong>
            @if($comment['date'])<time datetime="{{ $comment['date']->toIso8601String() }}">{{ $comment['date']->translatedFormat('j M Y') }}</time>@endif
        </header>
        <p class="post-copy" dir="auto">{{ $comment['content'] }}</p>
    @endif
    <div class="post-comment-actions">
        @if($comment['root'] && $showReplies)
            <a href="{{ route('pages.posts.replies', ['post' => $post, 'root' => $comment['id']]) }}#comments">{{ $ar ? 'عرض الردود' : 'View replies' }}</a>
        @endif
        @unless($comment['removed'])
            @if($comment['owned'])
                <details><summary>{{ $ar ? 'تعديل' : 'Edit' }}</summary>
                    <form method="post" action="{{ route('pages.posts.comments.edit', ['post' => $post, 'comment' => $comment['id']]) }}" class="post-discussion-form">
                        @csrf @method('PATCH')
                        <label>{{ $ar ? 'نص التعليق' : 'Comment text' }}<textarea name="content" required maxlength="4000" rows="3" dir="auto">{{ $comment['content'] }}</textarea></label>
                        <button class="btn-tactile-white" type="submit">{{ $ar ? 'حفظ' : 'Save changes' }}</button>
                    </form>
                </details>
                <details><summary>{{ $ar ? 'إزالة' : 'Remove' }}</summary>
                    <form method="post" action="{{ route('pages.posts.comments.remove', ['post' => $post, 'comment' => $comment['id']]) }}" class="post-discussion-form">
                        @csrf @method('DELETE')
                        <button class="btn-tactile-white" type="submit">{{ $ar ? 'تأكيد الإزالة' : 'Confirm removal' }}</button>
                    </form>
                </details>
            @endif
            @if($reporting)
                <x-user.post-report :action="route('pages.posts.comments.report', ['post' => $post, 'comment' => $comment['id']])" :comment="$comment['id']" />
            @endif
        @endunless
    </div>
</article>
