@php
    $links = [
        'dashboard' => ['space_dashboard','Dashboard'], 'community-feed' => ['explore','Community'],
        'messages' => ['chat','Messages'], 'trackers' => ['track_changes','My trackers'],
        'insights-and-recap' => ['insights','Insights and recap'], 'notifications' => ['notifications','Notifications'],
        'settings' => ['settings','Settings'],
    ];
@endphp
<aside class="sidebar">
    <div class="sidebar-top">
        <a class="brand" href="{{ route('pages.dashboard') }}"><span class="brand-icon icon" aria-hidden="true">verified</span><strong>Taqaddomi</strong></a>
        <div class="sidebar-add-wrap"><a class="sidebar-add btn-tactile-green" href="{{ route('pages.add-entry') }}"><span class="icon" aria-hidden="true">add_circle</span>{{ __('Add entry') }}</a></div>
        <nav class="navigation" aria-label="{{ __('Navigation') }}">
            @foreach($links as $name => [$icon,$label])
                <a href="{{ route('pages.'.$name) }}" @if(request()->routeIs('pages.'.$name)) class="selected" aria-current="page" @endif>
                    <span class="icon" aria-hidden="true">{{ $icon }}</span><span>{{ __($label) }}</span>
                </a>
            @endforeach
        </nav>
    </div>
    <a class="profile" href="{{ route('pages.profile') }}"><span class="avatar">{{ mb_substr(auth('web')->user()->full_name, 0, 1) }}</span><span class="profile-copy"><strong>{{ auth('web')->user()->full_name }}</strong><small dir="ltr">{{ '@'.auth('web')->user()->username }}</small></span></a>
</aside>
<nav class="bottom-nav" aria-label="{{ __('Mobile navigation') }}">
    @foreach(array_slice($links, 0, 4, true) + ['profile' => ['person','Profile']] as $name => [$icon,$label])
        <a href="{{ route('pages.'.$name) }}" @if(request()->routeIs('pages.'.$name)) class="selected" aria-current="page" @endif><span class="icon" aria-hidden="true">{{ $icon }}</span><span>{{ __($label) }}</span></a>
    @endforeach
</nav>
