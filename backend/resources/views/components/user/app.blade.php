@props(['title', 'current' => 'dashboard'])
@php
    $ar = app()->isLocale('ar');
    $theme = session('user_theme', 'system');
    $nextTheme = ['light' => 'dark', 'dark' => 'system', 'system' => 'light'][$theme] ?? 'light';
    $nextLocale = $ar ? 'en' : 'ar';
    $user = auth('web')->user();
    $parts = preg_split('/\s+/u', trim($user->full_name));
    $initial = mb_strtoupper(mb_substr($user->full_name, 0, 1));
    $profiles = app(\App\Services\Account\UserProfiles::class);
    $avatarUrl = $profiles->profile($user)['avatar_url'];
    $onboarding = $current === 'dashboard' ? ($profiles->settings($user)->onboarding_state ?? []) : [];
    $destinations = [
        ['dashboard', 'space_dashboard', 'Dashboard', 'لوحة التحكم', 'pages.dashboard'],
        ['community-feed', 'explore', 'Community & Discover', 'المجتمع والاكتشاف', 'pages.community-feed'],
        ['messages', 'chat', 'Messages', 'الرسائل', 'pages.messages'],
        ['my-trackers', 'track_changes', 'My Trackers', 'متتبعاتي', 'pages.trackers'],
        ['insights-and-recap', 'insights', 'Insights & Recap', 'الرؤى والملخص', 'pages.insights-and-recap'],
        ['notifications', 'notifications', 'Notifications', 'الإشعارات', 'pages.notifications'],
        ['settings', 'settings', 'Settings', 'الإعدادات', 'pages.settings'],
    ];
    $mobile = [
        ['dashboard', 'space_dashboard', 'Home', 'الرئيسية', 'pages.dashboard'],
        ['community-feed', 'explore', 'Community', 'المجتمع', 'pages.community-feed'],
        ['messages', 'chat', 'Messages', 'الرسائل', 'pages.messages'],
        ['my-trackers', 'track_changes', 'Trackers', 'المتتبعات', 'pages.trackers'],
        ['profile', 'person', 'Profile', 'الملف', 'pages.profile'],
    ];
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
<div class="user-app-root">
  <aside class="sidebar">
    <div class="sidebar-top">
      <a class="brand" href="{{ route('pages.dashboard') }}" aria-label="Taqaddomi home">
        <span class="brand-icon icon" aria-hidden="true">verified</span>
        <span><strong>Taqaddomi</strong></span>
      </a>
      <div class="sidebar-add-wrap">
        <a class="sidebar-add btn-tactile-green" href="{{ route('pages.add-entry') }}">
          <span class="icon" aria-hidden="true">add_circle</span><span>{{ $ar ? 'إضافة تقدم' : 'Add Entry' }}</span>
        </a>
      </div>
      <nav class="navigation" aria-label="{{ $ar ? 'التنقل الرئيسي' : 'Main navigation' }}">
        @foreach($destinations as [$key, $icon, $en, $arLabel, $route])
          <a href="{{ route($route) }}" @class(['selected' => $current === $key]) @if($current === $key) aria-current="page" @endif>
            <span class="nav-label"><i class="icon" aria-hidden="true">{{ $icon }}</i>{{ $ar ? $arLabel : $en }}</span>
            @if($key === 'my-trackers')<i class="active-dot" aria-hidden="true"></i>@endif
          </a>
        @endforeach
      </nav>
    </div>
    <a class="profile{{ $current === 'profile' ? ' is-current' : '' }}" href="{{ route('pages.profile') }}">
      <span class="avatar">@if($avatarUrl)<img src="{{ $avatarUrl }}" alt="">@else{{ $initial }}@endif</span>
      <span class="profile-copy"><strong>{{ $user->full_name }}</strong><small dir="ltr">{{ '@'.$user->username }}</small></span>
      <i class="icon profile-arrow" aria-hidden="true">expand_more</i>
    </a>
  </aside>

  <div class="main-area">
    <header class="topbar" x-data="{ accountOpen: false }" @keydown.escape="if (accountOpen) { accountOpen = false; $refs.accountTrigger.focus() }">
      <form class="search" method="get" action="{{ route('pages.trackers') }}" role="search">
        <span class="icon" aria-hidden="true">search</span>
        <input type="search" name="q" value="{{ $current === 'my-trackers' ? request('q', '') : '' }}" maxlength="150" placeholder="{{ $ar ? 'ابحث في المتتبعات والعادات...' : 'Search trackers, habits, streaks...' }}" aria-label="{{ $ar ? 'ابحث في متتبعاتك' : 'Search your trackers' }}">
      </form>
      <div class="top-actions">
        <form method="post" action="{{ route('pages.preferences') }}" class="top-actions" style="display:contents">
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
        @unless($user->hasVerifiedEmail())
          <div x-data="{ open: false }" @click.outside="open = false"
            @keydown.escape.stop="if (open) { open = false; $refs.trigger.focus() }">
            <button class="top-button icon-button email-verification-trigger" type="button" x-ref="trigger"
              @click="open = !open" :aria-expanded="open.toString()" aria-controls="user-email-verification"
              aria-label="{{ $ar ? 'البريد الإلكتروني غير مُفعّل' : 'Email not verified' }}">
              <span class="icon" aria-hidden="true">mark_email_unread</span>
            </button>
            <div id="user-email-verification" class="account-menu email-verification-menu" x-show="open" x-cloak>
              <p>{{ $ar ? 'بريدك الإلكتروني غير مُفعّل بعد.' : 'Your email is not verified yet.' }}</p>
              <x-user.action :action="url('/api/v1/user/auth/verification-resend')" :label="$ar ? 'إرسال رابط التفعيل' : 'Send verification link'" />
            </div>
          </div>
        @endunless
        <a class="top-button icon-button notification-trigger" href="{{ route('pages.notifications') }}"
          data-notification-count-url="{{ route('user.profile.notifications.unread') }}"
          data-notification-index-url="{{ route('user.profile.notifications.index') }}"
          @if(config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key'))
            data-reverb-key="{{ config('broadcasting.connections.reverb.key') }}"
            data-reverb-host="{{ config('broadcasting.browser.host') }}"
            data-reverb-port="{{ config('broadcasting.browser.port') }}"
            data-reverb-scheme="{{ config('broadcasting.browser.scheme') }}"
            data-notification-channel="private-users.{{ $user->id }}.notifications.{{ $user->auth_version }}"
            data-notification-auth-url="{{ route('user.profile.notifications.channel-auth') }}"
            data-notification-csrf="{{ csrf_token() }}"
          @endif
          aria-label="{{ $ar ? 'الإشعارات' : 'View notifications' }}">
          <span class="icon" aria-hidden="true">notifications</span>
          <span class="notification-badge" data-notification-badge hidden></span>
        </a>
        <button class="small-avatar" type="button" x-ref="accountTrigger" @click="accountOpen = !accountOpen" :aria-expanded="accountOpen.toString()" aria-controls="user-account-menu" aria-label="{{ $ar ? 'قائمة الحساب' : 'Account menu' }}">@if($avatarUrl)<img src="{{ $avatarUrl }}" alt="">@else{{ $initial }}@endif</button>
      </div>
      <div id="user-account-menu" class="account-menu" x-show="accountOpen" x-cloak @click.outside="accountOpen = false">
        <a href="{{ route('pages.profile') }}">{{ $ar ? 'الملف الشخصي' : 'Profile' }}</a>
        <a href="{{ route('pages.settings') }}">{{ $ar ? 'الإعدادات' : 'Settings' }}</a>
        <a href="{{ route('pages.security') }}">{{ $ar ? 'أمان الحساب والجلسات' : 'Account security and sessions' }}</a>
        <a href="{{ route('pages.change') }}">{{ $ar ? 'تغيير كلمة المرور' : 'Change password' }}</a>
        <form method="post" action="{{ route('pages.logout') }}">
          @csrf
          <button type="submit">{{ $ar ? 'تسجيل الخروج' : 'Log out' }}</button>
        </form>
      </div>
    </header>
    <div class="notification-toast-region" role="status" aria-live="polite" aria-atomic="true">
      <a class="notification-toast" data-notification-toast href="{{ route('pages.notifications') }}" hidden>
        <span class="icon" aria-hidden="true">notifications</span>
        {{ $ar ? 'لديك إشعار جديد' : 'You have a new notification' }}
      </a>
    </div>

    <main class="{{ match ($current) {
        'profile' => 'profile-page',
        'community-feed' => 'community-feed-page',
        default => 'dashboard-page',
    } }}">
      <div class="dashboard-content">
        @if($current === 'dashboard' && !($onboarding['completed'] ?? false) && !($onboarding['skipped'] ?? false))
          <p class="profile-feedback"><a href="{{ route('pages.onboarding') }}">{{ $ar ? 'أكمل إعداد حسابك (اختياري)' : 'Finish setting up your account (optional)' }}</a></p>
        @endif
        @if($errors->any())
          <ul role="alert" class="profile-feedback">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        @endif
        @if(session('status')) <p role="status" class="profile-feedback">{{ __(session('status')) }}</p> @endif
        {{ $slot }}
      </div>
    </main>

    <nav class="bottom-nav" aria-label="{{ $ar ? 'التنقل للهاتف' : 'Mobile navigation' }}">
      @foreach($mobile as [$key, $icon, $en, $arLabel, $route])
        <a href="{{ route($route) }}" @class(['selected' => $current === $key]) @if($current === $key) aria-current="page" @endif><span class="icon" aria-hidden="true">{{ $icon }}</span><span>{{ $ar ? $arLabel : $en }}</span></a>
      @endforeach
    </nav>
  </div>
</div>
</body>
</html>
