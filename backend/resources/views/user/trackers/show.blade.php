@php $owner = (bool) ($tracker['owner'] ?? false) && auth('web')->check(); @endphp
@if(auth('web')->check())
    <x-user.app :title="$tracker['title']" :current="$owner ? 'my-trackers' : ''">
        @include('user.trackers.partials.detail-content')
    </x-user.app>
@else
    <x-user.public-shell :title="$tracker['title']" main-class="dashboard-page">
        <div class="dashboard-content">
            @include('user.trackers.partials.detail-content')
        </div>
    </x-user.public-shell>
@endif
