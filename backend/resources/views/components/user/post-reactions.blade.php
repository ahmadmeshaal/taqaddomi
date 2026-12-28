@props(['post'])
@php
    $ar = app()->isLocale('ar');
    $engagement = $post['engagement'];
    $reactions = [
        'cheer' => ['🙌', $ar ? 'تشجيع' : 'Cheer'],
        'applaud' => ['👏', $ar ? 'تصفيق' : 'Applaud'],
        'love' => ['❤️', $ar ? 'أحببت' : 'Love'],
        'idea' => ['💡', $ar ? 'فكرة' : 'Idea'],
        'sad' => ['😢', $ar ? 'حزن' : 'Sad'],
    ];
@endphp
<div class="post-interactions">
    <div class="post-reactions" aria-label="{{ $ar ? 'التفاعلات' : 'Reactions' }}" role="group">
        @foreach($reactions as $name => [$symbol, $label])
            @php $selected = $name === $engagement['selected']; $count = $engagement['counts'][$name] ?? 0; @endphp
            @if($engagement['canParticipate'])
                <form method="post" action="{{ route($selected ? 'pages.posts.reaction.remove' : 'pages.posts.reaction.set', $post['id']) }}">
                    @csrf @method($selected ? 'DELETE' : 'PUT')
                    <input type="hidden" name="type" value="{{ $name }}">
                    <button @class(['post-reaction', 'is-selected' => $selected]) type="submit" aria-pressed="{{ $selected ? 'true' : 'false' }}"
                        aria-label="{{ $label }} ({{ $count }})"><span aria-hidden="true">{{ $symbol }}</span><small>{{ $count }}</small></button>
                </form>
            @elseif($count > 0)
                <span class="post-reaction" aria-label="{{ $label }} ({{ $count }})"><span aria-hidden="true">{{ $symbol }}</span><small>{{ $count }}</small></span>
            @endif
        @endforeach
    </div>
    <a class="post-comments-toggle" href="{{ route('pages.posts.show', $post['id']) }}#comments">
        <span class="icon" aria-hidden="true">chat_bubble</span>{{ $ar ? 'التعليقات' : 'Comments' }} ({{ $engagement['comments'] }})
    </a>
    @if($engagement['canSave'])
        <form method="post" action="{{ route('pages.posts.save', $post['id']) }}">
            @csrf @method($engagement['saved'] ? 'DELETE' : 'PUT')
            <button class="post-comments-toggle" type="submit" aria-pressed="{{ $engagement['saved'] ? 'true' : 'false' }}">
                <span class="icon" aria-hidden="true">{{ $engagement['saved'] ? 'bookmark_remove' : 'bookmark' }}</span>
                {{ $engagement['saved'] ? ($ar ? 'إلغاء الحفظ' : 'Unsave') : ($ar ? 'حفظ' : 'Save') }}
            </button>
        </form>
    @endif
</div>
