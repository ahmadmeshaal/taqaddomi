@php
    $ar = app()->isLocale('ar');
    $current = match (request()->path()) {
        'app/community-feed' => 'community-feed',
        'app/messages' => 'messages',
        'app/insights-and-recap' => 'insights-and-recap',
        'app/notifications' => 'notifications',
        default => '',
    };
    $arTitles = [
        'Community' => 'المجتمع',
        'Messages' => 'الرسائل',
        'Insights and recap' => 'الرؤى والملخص',
        'Notifications' => 'الإشعارات',
    ];
    $pageTitle = $ar ? ($arTitles[$title] ?? __($title)) : __($title);
@endphp
<x-user.app :title="$pageTitle" :current="$current">
    <section class="profile-panel settings-stack">
        <header>
            <span class="profile-eyebrow">{{ $ar ? 'قريباً' : 'COMING SOON' }}</span>
            <h1>{{ $pageTitle }}</h1>
        </header>
        <p>{{ $ar ? 'ستتوفر هذه الميزة في تحديث قادم.' : 'This feature will be available in a future update.' }}</p>
        <div><a class="btn-tactile-white" href="{{ route('pages.dashboard') }}">{{ $ar ? 'العودة إلى لوحة التحكم' : 'Back to dashboard' }}</a></div>
    </section>
</x-user.app>
