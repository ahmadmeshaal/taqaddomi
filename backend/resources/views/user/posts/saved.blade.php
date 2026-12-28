@php $ar = app()->isLocale('ar'); $title = $ar ? 'المنشورات المحفوظة' : 'Saved Posts'; @endphp
<x-user.app :title="$title" current="profile">
    <div class="profile-content post-page post-list">
        <header class="profile-page-heading"><h1>{{ $title }}</h1></header>
        @forelse($posts as $post)
            <x-user.post-card :post="$post" />
        @empty
            <p class="people-empty">{{ $ar ? 'لا توجد منشورات محفوظة متاحة.' : 'No saved posts are available.' }}</p>
        @endforelse
        <x-user.social-pagination :pages="$posts" />
    </div>
</x-user.app>
