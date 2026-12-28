@props(['post', 'source', 'requestId', 'version', 'audiences'])
@php
    $ar = app()->isLocale('ar');
    $labels = $ar ? ['private' => 'مسودة خاصة', 'followers' => 'المتابعون المقبولون', 'public' => 'عام']
        : ['private' => 'Private draft', 'followers' => 'Accepted followers', 'public' => 'Public'];
    $linked = $post['linked'] ?? (bool) $source;
    $action = $post ? route('pages.posts.update', $post['id']) : ($source ? route('pages.posts.store-linked', $source->id) : route('pages.posts.store'));
@endphp
<form class="community-post post-composer" method="post" enctype="multipart/form-data" action="{{ $action }}">
    @csrf
    @if($post)
        @method('PATCH')
        <input type="hidden" name="version" value="{{ $version }}">
    @else
        <input type="hidden" name="request_id" value="{{ old('request_id', $requestId) }}">
    @endif
    @if($linked)
        <p class="post-source">{{ $ar ? 'مشاركة إدخال تقدم موجود مع مرفقاته المصرّح بها.' : 'Share an existing progress entry with its authorized attachments.' }}</p>
    @endif
    <label for="post-content">{{ $ar ? 'النص' : 'Text' }}</label>
    <textarea id="post-content" name="content" maxlength="20000" rows="5" dir="auto">{{ old('content', $post['content'] ?? '') }}</textarea>
    @unless($linked)
        @if($post && $post['attachments'])
            <fieldset class="post-existing">
                <legend>{{ $ar ? 'المرفقات الحالية' : 'Existing attachments' }}</legend>
                @foreach($post['attachments'] as $attachment)
                    <label><input type="checkbox" name="remove_attachments[]" value="{{ $attachment['id'] }}">
                        {{ $ar ? 'إزالة المرفق' : 'Remove attachment' }} <a href="{{ $attachment['url'] }}" rel="noopener noreferrer nofollow" target="_blank">{{ $loop->iteration }}</a>
                    </label>
                @endforeach
            </fieldset>
        @endif
        <label for="post-files">{{ $ar ? 'الصور والفيديو' : 'Images and video' }}</label>
        <input id="post-files" type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm">
        <label for="post-link">{{ $ar ? 'رابط' : 'Link' }}</label>
        <input id="post-link" type="url" name="link" value="{{ old('link') }}" maxlength="2048" dir="ltr">
    @endunless
    <label for="post-visibility">{{ $ar ? 'من يمكنه العرض؟' : 'Who can see this?' }}</label>
    <select id="post-visibility" name="visibility" required>
        @foreach($audiences as $audience)
            <option value="{{ $audience }}" @selected(old('visibility', ($post['published'] ?? false) ? $post['visibility'] : 'private') === $audience)>{{ $labels[$audience] }}</option>
        @endforeach
    </select>
    <div class="post-footer">
        <a class="btn-tactile-white" href="{{ $post ? route('pages.posts.show', $post['id']) : route('pages.profile', ['tab' => 'posts']) }}">{{ $ar ? 'إلغاء' : 'Cancel' }}</a>
        <button class="btn-tactile-green" type="submit">{{ $ar ? 'حفظ المنشور' : 'Save post' }}</button>
    </div>
</form>
