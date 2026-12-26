@props(['title'])
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}" data-theme="{{ session('user_theme', 'system') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }} · {{ __('Taqaddomi') }}</title>
    @vite(['resources/css/user.css', 'resources/js/user.js'])
</head>
<body class="min-h-screen {{ auth('web')->check() ? 'user-app-root' : 'user-auth-root' }}">
@auth('web') <x-user.navigation /> @endauth
<div @class(['main-area' => auth('web')->check()])>
<header @class(['user-header', 'topbar' => auth('web')->check()])>
    @guest('web')<a class="brand" href="{{ route('pages.login') }}"><span class="brand-bolt material-symbols-outlined" aria-hidden="true">bolt</span> Taqaddomi</a>@endguest
    @auth('web')<details class="mobile-menu"><summary>{{ __('Navigation') }}</summary>
        @foreach(['add-entry'=>'Add entry','settings'=>'Settings','notifications'=>'Notifications','insights-and-recap'=>'Insights and recap','security'=>'Account security'] as $name=>$label)
            <a href="{{ route('pages.'.$name) }}">{{ __($label) }}</a>
        @endforeach
    </details>@endauth
    <form method="post" action="{{ route('pages.preferences') }}">
        @csrf
        <label>{{ __('Language') }} <select name="locale">
            <option value="ar" @selected(app()->isLocale('ar'))>العربية</option>
            <option value="en" @selected(app()->isLocale('en'))>English</option>
        </select></label>
        <label>{{ __('Theme') }} <select name="theme">
            @foreach(['system' => 'System', 'light' => 'Light', 'dark' => 'Dark'] as $key => $label)
                <option value="{{ $key }}" @selected(session('user_theme', 'system') === $key)>{{ __($label) }}</option>
            @endforeach
        </select></label>
        <button>{{ __('Apply') }}</button>
    </form>
</header>
<main>
    @if($errors->any())
        <ul role="alert">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    @endif
    @if(session('status')) <p role="status">{{ __(session('status')) }}</p> @endif
    {{ $slot }}
</main>
</div>
</body>
</html>
