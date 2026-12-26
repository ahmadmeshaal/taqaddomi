@props(['title', 'register' => false, 'nextTheme' => null])
@php
    $ar = app()->isLocale('ar');
    $theme = session('user_theme', 'system');
    $nextTheme ??= ['light' => 'dark', 'dark' => 'system', 'system' => 'light'][$theme] ?? 'light';
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $ar ? 'rtl' : 'ltr' }}" data-theme="{{ $theme }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="referrer" content="no-referrer">
  <title>{{ $title }} · Taqaddomi</title>
  @vite(['resources/css/auth.css', 'resources/js/user.js'])
</head>
<body>
<div class="user-auth-root reference-{{ $register ? 'register bg-[#FAF8F5] text-stone-800 min-h-screen flex flex-col justify-between' : 'login bg-[#FAF8F5] font-body-md text-body-md text-on-surface min-h-screen flex flex-col' }}">
  <header class="public-navbar sticky top-0 z-50 bg-[#FAF8F5]/90 backdrop-blur-md border-b border-[#ECE6D9]">
    <div class="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between gap-4">
      <a class="flex items-center gap-3 group shrink-0" href="{{ route('pages.login') }}" aria-label="Taqaddomi home">
        <div class="w-10 h-10 rounded-2xl bg-[#58cc02] flex items-center justify-center text-white border-2 border-[#46a302] border-b-4 border-b-[#347a01] shadow-sm group-hover:scale-105 transition-transform"><span class="material-symbols-outlined text-2xl font-black">bolt</span></div>
        <span class="text-xl font-black text-[#22221b] tracking-tight">Taqaddomi</span>
      </a>
      <nav class="hidden md:flex items-center gap-1.5 text-sm font-bold text-[#525046]" aria-label="Main navigation">
        @foreach([['Features', 'الميزات'], ['Community', 'المجتمع'], ['Pricing', 'الأسعار'], ['FAQ', 'الأسئلة']] as [$en, $arabic])
          <a aria-disabled="true" title="{{ $ar ? 'هذه الصفحة لم تُنفّذ بعد' : 'This page is not implemented yet' }}" class="px-4 py-1.5 rounded-full hover:text-[#22221b] hover:bg-[#ede7d8]/60 transition-all">{{ $ar ? $arabic : $en }}</a>
        @endforeach
      </nav>
      <form method="post" action="{{ route('pages.preferences') }}" class="flex items-center gap-3 shrink-0" x-data>
        @csrf
        <input type="hidden" name="locale" value="{{ app()->getLocale() }}" x-ref="locale">
        <input type="hidden" name="theme" value="{{ $theme }}" x-ref="theme">
        <button class="theme-toggle-public" type="submit" @click="$refs.theme.value = '{{ $nextTheme }}'" aria-label="{{ $ar ? 'المظهر' : 'Theme' }}" title="{{ $theme }}"><span class="material-symbols-outlined">{{ $theme === 'dark' ? 'dark_mode' : 'wb_sunny' }}</span></button>
        <div class="hidden sm:flex items-center bg-[#ede7d8] rounded-full p-1 border border-[#dfd7c4]">
          @foreach(['en' => 'EN', 'ar' => 'العربية'] as $value => $label)
            <button type="submit" @click="$refs.locale.value = '{{ $value }}'" aria-pressed="{{ app()->isLocale($value) ? 'true' : 'false' }}" class="{{ app()->isLocale($value) ? 'px-3 py-1 rounded-full text-xs font-black bg-white text-[#2b2b24] shadow-sm border border-[#ded5c2]' : 'px-3 py-1 rounded-full text-xs font-black text-[#757264] hover:text-[#2b2b24] transition-colors' }}">{{ $label }}</button>
          @endforeach
        </div>
        <button type="submit" class="theme-toggle-public mobile-language" @click="$refs.locale.value = '{{ $ar ? 'en' : 'ar' }}'" aria-label="{{ $ar ? 'تغيير اللغة' : 'Switch language' }}"><span class="material-symbols-outlined" aria-hidden="true">translate</span></button>
        <a class="hidden sm:inline-block text-xs font-bold text-[#525046] hover:text-[#22221b] px-3 py-2 transition-colors" href="{{ route('pages.login') }}">{{ $ar ? 'دخول' : 'Sign In' }}</a>
        <a class="btn-tactile-green font-black px-5 py-2.5 rounded-xl text-xs sm:text-sm flex items-center gap-1.5 cursor-pointer shadow-sm" href="{{ route('pages.register') }}"><span>{{ $ar ? 'ابدأ مجانًا' : 'Start Free' }}</span><span class="material-symbols-outlined text-base font-black" aria-hidden="true">{{ $ar ? 'arrow_back' : 'arrow_forward' }}</span></a>
      </form>
    </div>
  </header>
  <main class="{{ $register ? 'auth-page-signup flex flex-col items-center justify-center w-full' : 'auth-page-login flex-1 flex flex-col items-center justify-center w-full px-4 sm:px-6 py-8 sm:py-10' }}">
    {{ $slot }}
  </main>
  @unless($register)
    <footer class="w-full max-w-[1140px] mx-auto px-4 sm:px-6 py-5 text-center border-t border-[#ECE6D9]/60"><p class="text-xs text-stone-500 font-medium">{{ $ar ? '© 2025 تقدّمي. لنحتفل بالتقدم اليومي 🚀' : '© 2025 Taqaddomi. Built to celebrate daily momentum 🚀' }}</p></footer>
  @endunless
</div>
</body>
</html>
