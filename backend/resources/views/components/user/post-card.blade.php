@props(['post', 'detail' => false, 'reportable' => false])
@php $ar = app()->isLocale('ar'); @endphp
<article {{ $attributes->class('community-post') }}>
    <header class="post-header">
        <span class="post-avatar icon" aria-hidden="true">person</span>
        <div class="post-author"><strong>{{ $post['author'] }}</strong><bdi dir="ltr">{{ '@'.$post['username'] }}</bdi></div>
        @if($post['date'])<time class="post-date" datetime="{{ $post['date']->toIso8601String() }}">{{ $post['date']->translatedFormat('j M Y') }}</time>@endif
    </header>
    @if(filled($post['content']))<p class="post-copy" dir="auto">{{ $post['content'] }}</p>@endif
    @if($post['source'])
        <div class="post-source">
            <a href="{{ $post['source']['url'] }}"><span class="icon" aria-hidden="true">track_changes</span>{{ $post['source']['tracker'] }}</a>
            @if($post['source']['title'])<strong dir="auto">{{ $post['source']['title'] }}</strong>@endif
            @if($post['source']['content'])<p class="post-copy" dir="auto">{{ $post['source']['content'] }}</p>@endif
        </div>
    @elseif($post['linked'])
        <p class="post-date">{{ $ar ? 'إدخال التقدم غير متاح' : 'Progress entry unavailable' }}</p>
    @endif
    @if($post['attachments'])
        <div class="post-media-list">
            @foreach ($post['attachments'] as $attachment)
                @if($attachment['kind'] === 'image')
                    <a href="{{ $attachment['url'] }}"><img src="{{ $attachment['url'] }}" loading="lazy" alt="{{ $ar ? 'صورة مرفقة بالمنشور' : 'Image attached to the post' }}"></a>
                @elseif($attachment['kind'] === 'video')
                    <video controls playsinline preload="metadata" src="{{ $attachment['url'] }}" aria-label="{{ $ar ? 'فيديو المنشور' : 'Post video' }}"></video>
                @else
                    <a class="post-link" href="{{ $attachment['url'] }}" target="_blank" rel="noopener noreferrer nofollow" dir="ltr">{{ $attachment['url'] }}</a>
                @endif
            @endforeach
        </div>
    @endif
    <footer class="post-footer">
        <span>{{ ! $post['published'] ? ($ar ? 'مسودة خاصة' : 'Private draft') : ($post['visibility'] === 'followers' ? ($ar ? 'للمتابعين فقط' : 'Followers only') : ($ar ? 'عام' : 'Public')) }}</span>
        @unless($detail)<a href="{{ route('pages.posts.show', $post['id']) }}">{{ $ar ? 'عرض المنشور' : 'View post' }}</a>@endunless
    </footer>
    @if($post['engagement'] ?? null)<x-user.post-reactions :post="$post" />@endif
    @if($reportable && ($post['engagement']['canSave'] ?? false))
        <x-user.post-report :action="route('pages.posts.report', $post['id'])" />
    @endif
</article>
