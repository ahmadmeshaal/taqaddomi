@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $arabic) => $ar ? $arabic : $en;
@endphp
<x-user.app :title="$title" current="profile">
    <div class="profile-content social-relationships">
        <header class="profile-page-heading">
            <span class="profile-eyebrow">{{ $t('YOUR SPACE', 'مساحتك') }}</span>
            <h1>{{ $title }}</h1>
        </header>
        <section class="profile-panel">
            <nav class="social-tabs" aria-label="{{ $t('Relationships', 'علاقات المتابعة') }}">
                @foreach ($sections as $key => $label)
                    <a @class(['social-tab', 'is-active' => $key === $section]) @if($key === $section) aria-current="page" @endif
                        href="{{ route('pages.relationships', ['section' => $key]) }}">{{ $label }}</a>
                @endforeach
            </nav>
            <div class="social-actions social-lookup">
                <form method="get" action="{{ route('pages.relationships.lookup') }}" class="social-actions">
                    <label for="social-username">{{ $t('Exact username', 'اسم المستخدم الكامل') }}</label>
                    <input id="social-username" name="username" type="text" dir="ltr" maxlength="24" required>
                    <button class="btn-tactile-white" type="submit">{{ $t('Open profile', 'فتح الملف') }}</button>
                </form>
                <a href="{{ route('pages.relationships.trackers') }}">{{ $t('Followed trackers', 'المتتبعات التي أتابعها') }}</a>
            </div>
            <div class="people-list">
                @forelse ($people as $person)
                    <article class="person-row social-person">
                        <span class="person-avatar icon" aria-hidden="true">person</span>
                        <div class="person-copy">
                            @if($person['profile_url'])
                                <a href="{{ $person['profile_url'] }}" dir="ltr">{{ '@'.$person['username'] }}</a>
                            @else
                                <bdi dir="ltr">{{ '@'.$person['username'] }}</bdi>
                            @endif
                        </div>
                        <div class="social-actions">
                            @foreach ($person['actions'] as $action)
                                <x-user.social-action :route="$action['url']" :label="$action['label']" :primary="$action['primary']" />
                            @endforeach
                        </div>
                    </article>
                @empty
                    <p class="people-empty">{{ $t('Nothing to show here yet.', 'لا توجد عناصر لعرضها حاليًا.') }}</p>
                @endforelse
            </div>
            <x-user.social-pagination :pages="$people" />
        </section>
    </div>
</x-user.app>
