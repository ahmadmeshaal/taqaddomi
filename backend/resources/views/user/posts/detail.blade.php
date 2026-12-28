@php $ar = app()->isLocale('ar'); @endphp
<div class="profile-content post-page">
    <header class="profile-page-heading"><h1>{{ $title }}</h1></header>
    <x-user.post-card :post="$post" detail />
    @if($owner)
        <div class="post-footer post-owner-actions">
            <a class="btn-tactile-white" href="{{ route('pages.posts.edit', $post['id']) }}">{{ $ar ? 'تعديل' : 'Edit' }}</a>
            <details><summary>{{ $ar ? 'إزالة المنشور' : 'Remove post' }}</summary>
                <form method="post" action="{{ route('pages.posts.remove', $post['id']) }}">
                    @csrf
                    @method('DELETE')
                    <p>{{ $ar ? 'ستتم إزالة المنشور من ملفك، وسيبقى إدخال التقدم كما هو.' : 'This removes the post from your profile and keeps the progress entry.' }}</p>
                    <button class="btn-tactile-white" type="submit">{{ $ar ? 'تأكيد الإزالة' : 'Confirm removal' }}</button>
                </form>
            </details>
        </div>
    @endif
    @if($comments)
        @include('user.posts.discussion')
    @endif
</div>
