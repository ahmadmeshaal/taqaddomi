@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $arabic) => $ar ? $arabic : $en;
@endphp
<x-user.app :title="$t('Private profile', 'ملف خاص')" current="profile">
    <div class="profile-content social-relationships">
        <header class="profile-page-heading"><h1>{{ $t('Private profile', 'ملف خاص') }}</h1></header>
        <section class="profile-panel">
            <h2><bdi dir="ltr">{{ '@'.$target->username }}</bdi></h2>
            <x-user.user-follow-actions :target="$target->username" :state="$state" request-approval />
            @if($state === 'accepted')
                <h3>{{ $t('Shared profile details', 'تفاصيل الملف المشتركة') }}</h3>
                <div class="profile-about">
                    @foreach (['bio', 'occupation', 'country', 'city'] as $field)
                        @if(!empty($shared[$field]))<p>{{ $shared[$field] }}</p>@endif
                    @endforeach
                    @foreach ($shared['external_links'] ?? [] as $link)
                        <p><a href="{{ $link }}" target="_blank" rel="noopener noreferrer nofollow">{{ $link }}</a></p>
                    @endforeach
                    @foreach ($shared['interests'] ?? [] as $interest)
                        <span class="interest-chip">{{ $ar ? $interest['name_ar'] : $interest['name_en'] }}</span>
                    @endforeach
                </div>
            @endif
        </section>
        @if($posts)
            <section class="profile-panel post-list">
                <h2>{{ $t('Posts', 'المنشورات') }} <span dir="ltr">{{ $posts->total() }}</span></h2>
                @forelse($posts as $post)
                    <x-user.post-card :post="$post" />
                @empty
                    <p class="people-empty">{{ $t('No posts to show.', 'لا توجد منشورات لعرضها.') }}</p>
                @endforelse
                <x-user.social-pagination :pages="$posts" />
            </section>
        @endif
    </div>
</x-user.app>
