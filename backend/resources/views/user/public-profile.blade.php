@if(auth('web')->check())
    <x-user.app :title="$profile['full_name']" current="">
        @include('user.partials.profile-content')
    </x-user.app>
@else
    <x-user.public-shell :title="$profile['full_name']" main-class="profile-page">
        @include('user.partials.profile-content')
    </x-user.public-shell>
@endif
