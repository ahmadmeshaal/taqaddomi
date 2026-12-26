@php $ar = app()->isLocale('ar'); @endphp
<x-user.app :title="$ar ? 'ملفي الشخصي' : 'My Profile'" current="profile">
    @include('user.partials.profile-content')
</x-user.app>
