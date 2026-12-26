@props(['title', 'mainClass' => 'profile-page'])
@php
    $ar = app()->isLocale('ar');
    $theme = session('user_theme', 'system');
    $nextTheme = ['light' => 'dark', 'dark' => 'system', 'system' => 'light'][$theme] ?? 'light';
    $nextLocale = $ar ? 'en' : 'ar';
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $ar ? 'rtl' : 'ltr' }}" data-theme="{{ $theme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }} · Taqaddomi</title>
    @vite(['resources/css/application.css', 'resources/js/user.js'])
</head>
<body>
<div class="user-app-root public-profile-root">
    <div class="main-area">
        <header class="topbar">
            <a class="brand" href="{{ route('pages.login') }}" aria-label="Taqaddomi home">
                <span class="brand-icon icon" aria-hidden="true">verified</span>
                <span><strong>Taqaddomi</strong></span>
            </a>
            <div class="top-actions">
                <form method="post" action="{{ route('pages.preferences') }}" style="display:contents">
                    @csrf
                    <input type="hidden" name="locale" value="{{ $nextLocale }}">
                    <input type="hidden" name="theme" value="{{ $theme }}">
                    <button class="top-button language" type="submit" aria-label="{{ $ar ? 'تغيير اللغة' : 'Switch language' }}"><span class="icon" aria-hidden="true">translate</span><span>العربية / EN</span></button>
                </form>
                <form method="post" action="{{ route('pages.preferences') }}" style="display:contents">
                    @csrf
                    <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
                    <input type="hidden" name="theme" value="{{ $nextTheme }}">
                    <button class="top-button icon-button" type="submit" title="{{ $theme }}" aria-label="{{ $ar ? 'تبديل المظهر' : 'Switch theme' }}"><span class="icon" aria-hidden="true">{{ $theme === 'dark' ? 'dark_mode' : ($theme === 'system' ? 'brightness_auto' : 'wb_sunny') }}</span></button>
                </form>
                <a class="top-button" href="{{ route('pages.login') }}">{{ $ar ? 'دخول' : 'Sign In' }}</a>
                <a class="btn-tactile-green" href="{{ route('pages.register') }}">{{ $ar ? 'ابدأ مجانًا' : 'Start Free' }}</a>
            </div>
        </header>
        <main class="{{ $mainClass }}">
            {{ $slot }}
        </main>
    </div>
</div>
</body>
</html>
