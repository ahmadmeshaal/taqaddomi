@php $title = app()->isLocale('ar') ? 'المنشور' : 'Post'; @endphp
@if(auth('web')->check())
    <x-user.app :title="$title" current="profile">
        @include('user.posts.detail')
    </x-user.app>
@else
    <x-user.public-shell :title="$title">
        @include('user.posts.detail')
    </x-user.public-shell>
@endif
