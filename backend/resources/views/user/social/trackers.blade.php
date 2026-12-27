@php $ar = app()->isLocale('ar'); @endphp
<x-user.app :title="$ar ? 'المتتبعات التي أتابعها' : 'Followed trackers'" current="profile">
    <div class="profile-content social-relationships">
        <header class="profile-page-heading"><h1>{{ $ar ? 'المتتبعات التي أتابعها' : 'Followed trackers' }}</h1></header>
        <section class="profile-panel">
            <a href="{{ route('pages.relationships') }}">{{ $ar ? 'المتابعات' : 'Relationships' }}</a>
            <div class="people-list">
                @forelse ($trackers as $tracker)
                    <article class="person-row social-person">
                        <div class="person-copy">
                            @if($tracker['title'] !== null)
                                <a href="{{ route('pages.public-tracker', $tracker['id']) }}">{{ $tracker['title'] }}</a>
                            @else
                                {{ $ar ? 'متتبع غير متاح' : 'Unavailable tracker' }}
                            @endif
                        </div>
                        <x-user.social-action :route="route('pages.relationships.tracker-change', ['tracker' => $tracker['id'], 'operation' => 'unfollow'])" :label="$ar ? 'إلغاء المتابعة' : 'Unfollow'" />
                    </article>
                @empty
                    <p class="people-empty">{{ $ar ? 'لا تتابع أي متتبعات بعد.' : 'You do not follow any trackers yet.' }}</p>
                @endforelse
            </div>
            <x-user.social-pagination :pages="$trackers" />
        </section>
    </div>
</x-user.app>
