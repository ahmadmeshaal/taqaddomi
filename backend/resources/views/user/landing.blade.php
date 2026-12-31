@php
    $ar = app()->isLocale('ar');
    $theme = session('user_theme', 'system');
    $nextTheme = ['light' => 'dark', 'dark' => 'system', 'system' => 'light'][$theme] ?? 'light';
    $landingCopy = require base_path('lang/ar/landing.php');
    $landing = fn (string $en): string => $ar ? ($landingCopy[$en] ?? $en) : html_entity_decode($en, ENT_QUOTES | ENT_HTML5);
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $ar ? 'rtl' : 'ltr' }}" data-theme="{{ $theme }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="referrer" content="same-origin">
<title>Taqaddomi · {{ $ar ? 'تقدّمي' : 'Build daily momentum' }}</title>
@vite(['resources/css/landing.css', 'resources/js/user.js', 'resources/js/landing.js'])
</head>
<body class="landing-root min-h-screen flex flex-col">
<header class="public-navbar sticky top-0 z-50 bg-[#FAF8F5]/90 backdrop-blur-md border-b border-[#ECE6D9]">
    <div class="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between gap-4">
      <a class="flex items-center gap-3 group shrink-0" href="{{ url('/') }}" aria-label="Taqaddomi home">
        <div class="w-10 h-10 rounded-2xl bg-[#58cc02] flex items-center justify-center text-white border-2 border-[#46a302] border-b-4 border-b-[#347a01] shadow-sm group-hover:scale-105 transition-transform"><span class="material-symbols-outlined text-2xl font-black">bolt</span></div>
        <span class="text-xl font-black text-[#22221b] tracking-tight">Taqaddomi</span>
      </a>
      <nav class="hidden md:flex items-center gap-1.5 text-sm font-bold text-[#525046]" aria-label="{{ $ar ? 'التنقل الرئيسي' : 'Main navigation' }}">
        @foreach([['Features', 'الميزات', 'tracker-types'], ['Community', 'المجتمع', 'community-feed'], ['Pricing', 'الأسعار', 'pricing-faq'], ['FAQ', 'الأسئلة', 'faq']] as [$en, $arabic, $section])
          <a class="px-4 py-1.5 rounded-full hover:text-[#22221b] hover:bg-[#ede7d8]/60 transition-all" href="#{{ $section }}">{{ $ar ? $arabic : $en }}</a>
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
  </header><main class="flex-1" dir="{{ $ar ? 'rtl' : 'ltr' }}">
<!-- HERO SECTION -->
<section class="relative pt-12 pb-24 md:py-24 overflow-hidden">
<!-- Playful fluid aura backgrounds -->
<div class="absolute -top-24 -left-20 w-96 h-96 rounded-full bg-brand-200/40 blur-3xl pointer-events-none animate-pulse-soft"></div>
<div class="absolute top-1/4 right-0 w-[30rem] h-[30rem] rounded-full bg-amber-200/40 blur-3xl pointer-events-none"></div>
<div class="absolute bottom-0 left-1/3 w-80 h-80 rounded-full bg-gem-100/50 blur-3xl pointer-events-none"></div>
<div class="max-w-7xl mx-auto px-6 relative">
<div class="grid grid-cols-1 lg:grid-cols-12 gap-14 items-center">
<!-- Left: Catchy Copy & CTAs -->
<div class="lg:col-span-6 flex flex-col items-start text-left z-10">
<!-- Arabic + Creator Badge -->

<h1 class="text-4xl sm:text-5xl lg:text-6xl font-black text-[#22221b] leading-tight mb-6 tracking-tight"><span class="block">{{ $landing('Don’t just check it off.') }}</span><span class="relative inline-block text-brand-600 mt-1">{{ $landing('Show how you got there.') }}<svg class="absolute -bottom-2.5 left-0 w-full overflow-visible" fill="none" height="12" viewBox="0 0 200 12" xmlns="http://www.w3.org/2000/svg"><path d="M2 9C40 2 80 12 110 5C140 -2 170 11 198 6" stroke="#75db28" stroke-linecap="round" stroke-width="5"></path></svg></span></h1>
<p class="text-base sm:text-lg font-bold text-[#615e51] leading-relaxed max-w-xl mb-9">{{ $landing('Track your goals with real notes, photos and streaks, and share your journey with people working toward the same thing.') }}</p>
<div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-4 w-full sm:w-auto mb-10">
<a class="btn-tactile-green text-center text-base font-black px-8 py-4 rounded-full flex items-center justify-center gap-2.5 shadow-lg" href="{{ route('pages.register') }}">
<span class="material-symbols-outlined text-2xl">rocket_launch</span>
<span class="">{{ $landing('Start Free Journey') }}</span>
</a>
<a class="btn-tactile-white text-center text-base font-black px-6 py-3.5 rounded-full flex items-center justify-center gap-3 cursor-pointer group shadow-sm" href="#how-it-works"><span class="w-8 h-8 rounded-full bg-amber-100 border border-amber-300 text-streak-600 flex items-center justify-center shadow-xs group-hover:scale-110 transition-transform"><span class="material-symbols-outlined text-lg" style="font-variation-settings: 'FILL' 1;">play_arrow</span></span><span class="text-[#22221b]">{{ $landing('Watch How It Works') }}</span></a>
</div>
<!-- Social Proof Bar -->
</div>
<!-- Right: Interactive Tactile Mockup Widget with Floating Achievement Badges -->
<div class="lg:col-span-6 relative mt-6 lg:mt-0">
<!-- Floating Pill 1: Streak (Top Right) -->
<div class="absolute -top-6 right-2 sm:right-6 z-20 tactile-pill px-4 py-2 rounded-2xl flex items-center gap-2 animate-float-slow hover:scale-105 transition-transform bg-white/95">
<span class="text-xl animate-flame-glow">🔥</span>
<div>
<span class="text-[10px] font-black uppercase text-streak-600 block leading-tight">{{ $landing('Momentum') }}</span>
<span class="text-xs font-black text-[#22221b]">{{ $landing('48-Day Active Streak') }}</span>
</div>
</div>
<!-- Floating Pill 2: Shield Saved (Bottom Left) -->
<div class="absolute -bottom-6 -left-4 sm:-left-6 z-20 tactile-pill px-4 py-2.5 rounded-2xl flex items-center gap-2.5 animate-float-delayed hover:scale-105 transition-transform bg-white/95">
<div class="w-8 h-8 rounded-xl bg-brand-100 flex items-center justify-center text-brand-700 text-base">🛡️</div>
<div>
<span class="text-[10px] font-black uppercase text-brand-700 block leading-tight">{{ $landing('Streak Shield') }}</span>
<span class="text-xs font-black text-[#22221b]">{{ $landing('Rest Day Protected') }}</span>
</div>
</div>
<!-- Floating Pill 3: XP Burst (Top Left) -->
<div class="absolute top-16 -left-6 z-20 tactile-pill px-3.5 py-1.5 rounded-2xl flex items-center gap-2 animate-float-fast hover:scale-105 transition-transform bg-white/95 hidden sm:flex">
<span class="text-base text-yellow-500 font-black">✨</span>
<span class="text-xs font-black text-amber-800">{{ $landing('+50 XP Deep Focus') }}</span>
</div>
<!-- Main Interactive Card -->
<div class="tactile-card-xl p-6 sm:p-7 relative bg-white">
<!-- Header Bar -->
<div class="flex items-center justify-between pb-4 mb-4 border-b-2 border-[#f0ebd9]">
<div class="flex items-center gap-3">
<div class="w-10 h-10 rounded-xl bg-brand-500 text-white flex items-center justify-center border-2 border-brand-600 border-b-4 border-b-brand-700">
<span class="material-symbols-outlined text-xl font-bold">calendar_month</span>
</div>
<div>
<div class="text-sm font-black text-[#22221b]">{{ $landing('Today\'s Rituals') }}</div>
<div class="text-[11px] font-bold text-[#757264]">{{ $landing('Thursday • 3 of 4 Completed') }}</div>
</div>
</div>
<!-- Interactive Tab Switcher -->
<div class="flex items-center bg-[#f4eee1] p-1 rounded-xl border border-[#e4dccb] text-xs font-black">
<button class="px-3 py-1 rounded-lg bg-white text-brand-700 shadow-sm border border-[#ded5c2]" id="tab-daily" data-hero-tab="daily">{{ $landing('Daily Habits') }}</button>
<button class="px-3 py-1 rounded-lg text-[#757264] hover:text-[#22221b] transition-colors" id="tab-journey" data-hero-tab="journey">{{ $landing('Milestones') }}</button>
</div>
</div>
<!-- TAB 1: DAILY HABITS CONTENT -->
<div class="space-y-4" id="content-daily">
<!-- Streak & Multiplier Stat Bar -->
<div class="grid grid-cols-2 gap-3">
<div class="bg-gradient-to-br from-[#fff7ed] to-[#ffedd5] border-2 border-[#fed7aa] border-b-4 border-b-[#fdba74] p-3 rounded-2xl flex items-center gap-3">
<div class="w-10 h-10 rounded-xl bg-white/90 flex items-center justify-center text-2xl shadow-sm">🔥</div>
<div>
<span class="text-[10px] uppercase font-black tracking-wider text-streak-700 block">{{ $landing('Current Streak') }}</span>
<span class="text-lg font-black text-[#22221b]">{{ $landing('48 Days') }}</span>
</div>
</div>
<div class="bg-gradient-to-br from-[#f0f9ff] to-[#e0f2fe] border-2 border-[#bae6fd] border-b-4 border-b-[#7dd3fc] p-3 rounded-2xl flex items-center gap-3">
<div class="w-10 h-10 rounded-xl bg-white/90 flex items-center justify-center text-2xl shadow-sm">⚡</div>
<div>
<span class="text-[10px] uppercase font-black tracking-wider text-gem-600 block">{{ $landing('XP Multiplier') }}</span>
<span class="text-lg font-black text-[#22221b]">{{ $landing('2.5x Multiplier') }}</span>
</div>
</div>
</div>
<!-- Interactive Habit Items with realistic toggle buttons -->
<div class="space-y-2.5">
<!-- Habit 1 -->
<div class="flex items-center justify-between p-3.5 bg-[#fbfaf6] hover:bg-[#f6f2e8] border-2 border-[#ede6d5] border-b-4 border-b-[#ded5bf] rounded-2xl transition-colors">
<div class="flex items-center gap-3">
<div class="w-9 h-9 rounded-xl bg-blue-100 border border-blue-200 flex items-center justify-center text-base">💻</div>
<div>
<div class="text-xs sm:text-sm font-black text-[#22221b]">{{ $landing('Deep Work Code Block (90m)') }}</div>
<div class="text-[10px] font-bold text-streak-600 flex items-center gap-1">
<span class="">{{ $landing('🔥 48 days streak') }}</span>
<span class="text-[#b3ac9b]">•</span>
<span class="text-brand-600">{{ $landing('+60 XP') }}</span>
</div>
</div>
</div>
<span class="habit-check-btn checked">
<span class="material-symbols-outlined text-sm font-bold">check</span>
</span>
</div>
<!-- Habit 2 -->
<div class="flex items-center justify-between p-3.5 bg-[#fbfaf6] hover:bg-[#f6f2e8] border-2 border-[#ede6d5] border-b-4 border-b-[#ded5bf] rounded-2xl transition-colors">
<div class="flex items-center gap-3">
<div class="w-9 h-9 rounded-xl bg-emerald-100 border border-emerald-200 flex items-center justify-center text-base">🏃</div>
<div>
<div class="text-xs sm:text-sm font-black text-[#22221b]">{{ $landing('Morning 5K Trail Run') }}</div>
<div class="text-[10px] font-bold text-gem-600 flex items-center gap-1">
<span class="">{{ $landing('⚡ Logged at 06:45 AM') }}</span>
<span class="text-[#b3ac9b]">•</span>
<span class="text-brand-600">{{ $landing('+50 XP') }}</span>
</div>
</div>
</div>
<span class="habit-check-btn checked">
<span class="material-symbols-outlined text-sm font-bold">check</span>
</span>
</div>
<!-- Habit 3 -->
<div class="flex items-center justify-between p-3.5 bg-[#fbfaf6] hover:bg-[#f6f2e8] border-2 border-[#ede6d5] border-b-4 border-b-[#ded5bf] rounded-2xl transition-colors">
<div class="flex items-center gap-3">
<div class="w-9 h-9 rounded-xl bg-amber-100 border border-amber-200 flex items-center justify-center text-base">📖</div>
<div>
<div class="text-xs sm:text-sm font-black text-[#22221b]">{{ $landing('Read 20 Pages (Al-Muqaddimah)') }}</div>
<div class="text-[10px] font-bold text-amber-700">{{ $landing('Ready to complete for today') }}</div>
</div>
</div>
<span class="habit-check-btn unchecked">
<span class="material-symbols-outlined text-sm font-bold">check</span>
</span>
</div>
</div>
<!-- Consistency Progress Bar -->
<div class="pt-2">
<div class="flex justify-between items-center text-xs font-black text-[#525046] mb-1.5">
<span class="flex items-center gap-1.5">
<span class="text-brand-600 font-black">●</span>
                    {{ $landing('Weekly Consistency') }}
                  </span>
<span class="text-brand-700 bg-brand-100 px-2 py-0.5 rounded-full font-black border border-brand-200 text-[11px]">{{ $landing('88% Target Reached') }}</span>
</div>
<div class="w-full h-3.5 bg-[#ede6d5] rounded-full overflow-hidden p-0.5 border border-[#dfd6c0]">
<div class="h-full bg-gradient-to-r from-brand-500 to-brand-400 rounded-full transition-all duration-500 shadow-inner" style="width: 88%;"></div>
</div>
</div>
</div>
<!-- TAB 2: MILESTONES CONTENT (HIDDEN BY DEFAULT) -->
<div class="hidden space-y-4 py-2" id="content-journey">
<div class="p-4 rounded-2xl bg-amber-50 border-2 border-amber-200 border-b-4 border-b-amber-300 text-center">
<div class="text-3xl mb-1">👑</div>
<div class="text-xs font-black text-amber-900 uppercase tracking-wider">{{ $landing('Upcoming Milestone') }}</div>
<div class="text-base font-black text-[#22221b]">{{ $landing('Day 50: The Titan Master Badge') }}</div>
<div class="text-xs font-bold text-amber-800 mt-1">{{ $landing('Only 2 days remaining to claim permanent status!') }}</div>
</div>
<div class="grid grid-cols-3 gap-2 text-center text-xs font-bold">
<div class="p-2.5 rounded-xl bg-[#f8f5ed] border border-[#e4dccb]">
<div class="font-black text-brand-600">{{ $landing('Day 7 ✓') }}</div>
<div class="text-[11px] text-[#787364]">{{ $landing('Shield Unlocked') }}</div>
</div>
<div class="p-2.5 rounded-xl bg-[#f8f5ed] border border-[#e4dccb]">
<div class="font-black text-brand-600">{{ $landing('Day 21 ✓') }}</div>
<div class="text-[11px] text-[#787364]">{{ $landing('Habit Autopilot') }}</div>
</div>
<div class="p-2.5 rounded-xl bg-amber-100/70 border border-amber-300">
<div class="font-black text-amber-800">{{ $landing('Day 50 🔒') }}</div>
<div class="text-[11px] text-amber-900">{{ $landing('Titan Trophy') }}</div>
</div>
</div>
</div>
</div>
</div>
</div>
</div>
</section>
<!-- INTERACTIVE PLAYGROUND: STREAK SIMULATOR WIDGET -->
<!-- SECTION: THE 50-DAY JOURNEY ROADMAP (ILLUSTRATED PROGRESSION) -->
<!-- SECTION: ENGINEERED FOR CONSISTENCY (4 DISTINCT THEMED PILLARS) -->
<!-- SECTION: REAL USER STORIES (SOCIAL PROOF WITH HABIT BADGES) -->
<!-- SECTION: CALL TO ACTION -->
<!-- SECTION 2: THE PROBLEM -->
<!-- SECTION 3: HOW IT WORKS -->
<section class="py-24 bg-[#F6F3EC] border-b border-[#ECE6D9]" id="how-it-works">
<div class="max-w-6xl mx-auto px-6 text-center"><div class="text-center max-w-xl mx-auto mb-16"><h2 class="text-3xl md:text-5xl font-black text-[#22221b] mb-4 tracking-tight leading-tight">{{ $landing('How it') }} <span class="text-brand-600">{{ $landing('works.') }}</span></h2><p class="text-base md:text-lg font-bold text-[#686354] leading-relaxed">{{ $landing('Three steps to momentum.') }}</p></div><div class="grid grid-cols-1 md:grid-cols-3 gap-8 text-left"><div class="tactile-card-lg p-6 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-6 border-b-brand-600 flex flex-col justify-between relative group hover:scale-[1.02] transition-transform"><div class="absolute top-0 right-0 w-28 h-28 bg-brand-50/80 rounded-bl-full pointer-events-none -z-0"></div><div class="relative z-10"><div class="flex items-center justify-between mb-4"><span class="w-9 h-9 rounded-2xl bg-brand-500 text-white font-black text-sm flex items-center justify-center border-2 border-brand-600 shadow-sm shadow-brand-500/30">1</span><span class="text-[11px] font-black text-brand-700 uppercase tracking-wider bg-brand-100/70 border border-brand-200 px-2.5 py-0.5 rounded-full">{{ $landing('⚡ Setup') }}</span></div><h3 class="text-lg font-black text-[#22221b] mb-2">{{ $landing('Create a tracker') }}</h3><p class="text-xs font-bold text-[#686558] leading-relaxed mb-6">{{ $landing('Choose Daily or Flexible, pick a category, set an optional deadline, and establish your rhythm.') }}</p></div><div class="p-3.5 bg-[#FAF8F5] rounded-xl border border-brand-200/80 space-y-2 relative z-10 shadow-xs"><div class="text-[11px] font-black text-[#757264] uppercase flex items-center gap-1.5"><span class="">{{ $landing('Tracker Type') }}</span><span class="w-1.5 h-1.5 rounded-full bg-brand-500"></span></div><div class="flex items-center gap-2"><span class="px-2.5 py-1 rounded-lg bg-brand-500 text-white text-xs font-black shadow-xs flex items-center gap-1 border-b-2 border-brand-700"><span class="material-symbols-outlined text-sm font-black">check</span> {{ $landing('Daily') }}</span><span class="px-2.5 py-1 rounded-lg bg-white border border-[#ded5c2] text-[#757264] text-xs font-bold hover:border-brand-300">{{ $landing('Flexible') }}</span></div><div class="pt-1 text-[11px] font-extrabold text-[#22221b] flex items-center justify-between border-t border-[#ede6d5]"><span class="flex items-center gap-1">{{ $landing('🎯 Goal: Read 20 Mins') }}</span><span class="text-brand-800 bg-brand-100 border border-brand-300 px-2.5 py-0.5 rounded-full text-[10px] font-black shadow-xs">{{ $landing('3 Months') }}</span></div></div></div><div class="tactile-card-lg p-6 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-6 border-b-[#ff9600] flex flex-col justify-between relative group hover:scale-[1.02] transition-transform"><div class="absolute top-0 right-0 w-28 h-28 bg-amber-50/80 rounded-bl-full pointer-events-none -z-0"></div><div class="relative z-10"><div class="flex items-center justify-between mb-4"><span class="w-9 h-9 rounded-2xl bg-[#ff9600] text-white font-black text-sm flex items-center justify-center border-2 border-[#e07e00] shadow-sm shadow-amber-500/30">2</span><span class="text-[11px] font-black text-streak-700 uppercase tracking-wider bg-amber-100 border border-amber-300 px-2.5 py-0.5 rounded-full">{{ $landing('✍️ Log') }}</span></div><h3 class="text-lg font-black text-[#22221b] mb-2">{{ $landing('Add an entry') }}</h3><p class="text-xs font-bold text-[#686558] leading-relaxed mb-6">{{ $landing('A note plus a photo, video or link. Choose to publish it to your followers or keep it completely private.') }}</p></div><div class="p-3.5 bg-gradient-to-br from-[#fffdfa] to-[#fbf7ee] rounded-xl border border-amber-200/80 space-y-2 relative z-10 shadow-xs"><div class="text-xs font-bold text-[#22221b] bg-white p-2.5 rounded-lg border border-amber-200/70 shadow-2xs">{{ $landing('"Hit day 14! Finally mastered async streams in Dart... 🚀"') }}</div><div class="flex items-center justify-between pt-1"><div class="flex items-center gap-2 text-amber-700"><span class="material-symbols-outlined text-sm bg-amber-100/70 p-1 rounded-md border border-amber-200">photo_camera</span><span class="material-symbols-outlined text-sm bg-amber-100/70 p-1 rounded-md border border-amber-200">link</span></div><span class="px-2.5 py-0.5 rounded-full bg-brand-100 text-brand-800 text-[10px] font-black border border-brand-300 flex items-center gap-1 shadow-2xs">{{ $landing('🌱 Public') }}</span></div></div></div><div class="tactile-card-lg p-6 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-6 border-b-[#0284c7] flex flex-col justify-between relative group hover:scale-[1.02] transition-transform"><div class="absolute top-0 right-0 w-28 h-28 bg-blue-50/80 rounded-bl-full pointer-events-none -z-0"></div><div class="relative z-10"><div class="flex items-center justify-between mb-4"><span class="w-9 h-9 rounded-2xl bg-[#0284c7] text-white font-black text-sm flex items-center justify-center border-2 border-[#0369a1] shadow-sm shadow-blue-500/30">3</span><span class="text-[11px] font-black text-blue-900 uppercase tracking-wider bg-blue-100 border border-blue-200 px-2.5 py-0.5 rounded-full">{{ $landing('🚀 Momentum') }}</span></div><h3 class="text-lg font-black text-[#22221b] mb-2">{{ $landing('Watch it grow') }}</h3><p class="text-xs font-bold text-[#686558] leading-relaxed mb-6">{{ $landing('Your streak builds, your calendar fills with green, and people follow your real-time journey.') }}</p></div><div class="p-3.5 bg-gradient-to-br from-[#f8fbff] to-[#f0f8ff] rounded-xl border border-blue-200/80 flex items-center justify-between relative z-10 shadow-xs"><div class="flex items-center gap-3"><div class="w-10 h-10 rounded-xl bg-amber-100 border border-amber-300 flex items-center justify-center text-xl shadow-2xs animate-flame-glow">🔥</div><div><div class="text-xs font-black text-[#22221b] flex items-center gap-1.5">{{ $landing('14 Day Streak') }} <span class="text-brand-600 text-[10px]">{{ $landing('● Active') }}</span></div><div class="text-[10px] font-bold text-brand-700 bg-brand-100/60 px-2 py-0.5 rounded-md inline-block mt-0.5">{{ $landing('+3 new followers today') }}</div></div></div><div class="w-8 h-8 rounded-xl bg-white border border-blue-200 flex items-center justify-center text-blue-600 shadow-2xs"><span class="material-symbols-outlined text-brand-600 font-black text-lg">trending_up</span></div></div></div></div></div>
</section>
<!-- SECTION 4: TWO TRACKER TYPES -->
<section class="py-24 bg-[#FAF8F5] border-b border-[#ECE6D9]" id="tracker-types">
<div class="max-w-6xl mx-auto px-6">
<div class="text-center max-w-xl mx-auto mb-16"><h2 class="text-3xl md:text-5xl font-black text-[#22221b] mb-4 tracking-tight leading-tight">{{ $landing('Daily or') }} <span class="text-brand-600">{{ $landing('Flexible.') }}</span></h2><p class="text-base md:text-lg font-bold text-[#686354] leading-relaxed">{{ $landing('Choose the cadence that fits your goals.') }}</p></div>
<div class="grid grid-cols-1 md:grid-cols-2 gap-8"><div class="tactile-card-lg p-8 bg-white rounded-2xl border-2 border-brand-200 border-b-6 border-b-brand-600 flex flex-col justify-between relative overflow-hidden group shadow-md hover:scale-[1.01] transition-all">
<div class="absolute -top-10 -right-10 w-40 h-40 bg-brand-100/50 rounded-full blur-2xl group-hover:scale-125 transition-transform"></div>
<div class="relative z-10">
<div class="flex items-center justify-between mb-4">
<span class="px-3 py-1 rounded-full bg-brand-100 text-brand-800 text-xs font-black border border-brand-300 uppercase tracking-wide flex items-center gap-1.5 shadow-2xs">
<span class="w-2 h-2 rounded-full bg-brand-500 animate-pulse"></span> {{ $landing('Daily Cadence') }}
</span>
<span class="text-xs font-black text-[#787364] bg-[#fbfaf6] px-2.5 py-1 rounded-lg border border-[#ede6d5]">{{ $landing('Day by Day') }}</span>
</div>
<h3 class="text-2xl font-black text-[#22221b] mb-2 flex items-center gap-2">{{ $landing('Daily') }} <span class="text-xl">🌱</span></h3>
<p class="text-sm font-bold text-[#686558] leading-relaxed mb-6">
{{ $landing('Document your journey every single day. Entries automatically become Day 1, Day 2, Day 3... building an unbroken timeline of growth.') }}
</p>
<div class="text-xs font-bold text-[#757264] mb-6 flex items-center gap-2 p-2.5 rounded-xl bg-brand-50/60 border border-brand-200/70">
<span class="material-symbols-outlined text-sm text-brand-600">lightbulb</span>
<span class="">{{ $landing('Example:') }} <strong class="text-[#22221b] font-black">{{ $landing('Learn Flutter in 3 Months') }}</strong></span>
</div>
</div>
<div class="p-4 bg-gradient-to-br from-[#fafcf7] to-[#f4f9ef] rounded-2xl border-2 border-brand-200/80 space-y-3 relative z-10 shadow-sm">
<div class="flex items-center justify-between">
<div class="flex items-center gap-2">
<span class="text-xs font-black text-white bg-brand-500 px-3 py-1 rounded-lg border-b-2 border-brand-700 shadow-xs">{{ $landing('Day 12') }}</span>
<span class="text-xs font-black text-[#22221b]">{{ $landing('State Management Basics') }}</span>
</div>
<span class="text-xs font-black text-streak-700 bg-gradient-to-r from-amber-100 to-amber-200/80 border border-amber-300 px-3 py-1 rounded-full shadow-2xs flex items-center gap-1">
<span class="">🔥</span> {{ $landing('12-day streak') }}
</span>
</div>
<p class="text-xs font-bold text-[#686558] bg-white p-3 rounded-xl border border-brand-100/90 shadow-2xs">{{ $landing('Built a reactive cart counter using Provider. Smooth flow and clean code separation!') }}</p>
</div>
</div>
<div class="tactile-card-lg p-8 bg-white rounded-2xl border-2 border-blue-200 border-b-6 border-b-[#0284c7] flex flex-col justify-between relative overflow-hidden group shadow-md hover:scale-[1.01] transition-all">
<div class="absolute -top-10 -right-10 w-40 h-40 bg-blue-100/50 rounded-full blur-2xl group-hover:scale-125 transition-transform"></div>
<div class="relative z-10">
<div class="flex items-center justify-between mb-4">
<span class="px-3 py-1 rounded-full bg-blue-100 text-blue-900 text-xs font-black border border-blue-200 uppercase tracking-wide flex items-center gap-1.5 shadow-2xs">
<span class="w-2 h-2 rounded-full bg-blue-500 animate-pulse"></span> {{ $landing('Custom Frequency') }}
</span>
<span class="text-xs font-black text-[#787364] bg-[#fbfaf6] px-2.5 py-1 rounded-lg border border-[#ede6d5]">{{ $landing('Session Based') }}</span>
</div>
<h3 class="text-2xl font-black text-[#22221b] mb-2 flex items-center gap-2">{{ $landing('Flexible') }} <span class="text-xl">⚡</span></h3>
<p class="text-sm font-bold text-[#686558] leading-relaxed mb-6">
{{ $landing('For habits, sessions, and milestone attempts where daily pressure doesn\'t fit. You decide when and how often to record.') }}
</p>
<div class="text-xs font-bold text-[#757264] mb-6 flex items-center gap-2 p-2.5 rounded-xl bg-blue-50/60 border border-blue-200/70">
<span class="material-symbols-outlined text-sm text-blue-700">lightbulb</span>
<span class="">{{ $landing('Examples:') }} <strong class="text-[#22221b] font-black">{{ $landing('Gym 4x a week, Break my 5K record') }}</strong></span>
</div>
</div>
<div class="p-4 bg-gradient-to-br from-[#f8fbff] to-[#f0f7ff] rounded-2xl border-2 border-blue-200/80 space-y-3 relative z-10 shadow-sm">
<div class="flex items-center justify-between">
<div class="flex items-center gap-2">
<span class="text-xs font-black text-white bg-[#0284c7] px-3 py-1 rounded-lg border-b-2 border-[#0369a1] shadow-xs">{{ $landing('Attempt 3') }}</span>
<span class="text-xs font-black text-[#22221b]">{{ $landing('Interval Training Session') }}</span>
</div>
<span class="text-xs font-black text-blue-900 bg-blue-100 border border-blue-200 px-3 py-1 rounded-full shadow-2xs flex items-center gap-1">
<span class="">🎯</span> {{ $landing('3 of 4 this week') }}
</span>
</div>
<div class="space-y-1.5 pt-1">
<div class="flex justify-between text-[11px] font-black text-blue-900">
<span class="">{{ $landing('Target Progress') }}</span>
<span class="">75%</span>
</div>
<div class="w-full h-3 bg-[#ede6d5] rounded-full overflow-hidden p-0.5 border border-[#dfd6c0]">
<div class="h-full bg-gradient-to-r from-blue-500 to-brand-500 rounded-full transition-all duration-500 shadow-inner" style="width: 75%;"></div>
</div>
</div>
</div>
</div></div>
</div>
</section>
<!-- SECTION 5: CALENDAR AND STREAKS -->
<section class="py-24 bg-[#F6F3EC] border-b border-[#ECE6D9]" id="calendar-streaks">
<div class="max-w-6xl mx-auto px-6">
<div class="text-center max-w-xl mx-auto mb-16"><h2 class="text-3xl md:text-5xl font-black text-[#22221b] mb-4 tracking-tight leading-tight">{{ $landing('Visual') }} <span class="text-brand-600">{{ $landing('consistency.') }}</span></h2><p class="text-base md:text-lg font-bold text-[#686354] leading-relaxed">{{ $landing('A clear log of showing up every day.') }}</p></div>
<div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
<!-- Left Side: Realistic Calendar Mockup -->
<div class="lg:col-span-7">
<div class="tactile-card-xl bg-white p-7 rounded-2xl border-2 border-[#ebe3d0] border-b-6 border-b-[#ded5bf] shadow-sm">
<div class="flex items-center justify-between pb-4 mb-5 border-b-2 border-[#f0ebd9]">
<div class="flex items-center gap-2">
<span class="text-base font-black text-[#22221b]">{{ $landing('October 2025') }}</span>
<span class="text-xs font-bold text-[#787364]">{{ $landing('Overview') }}</span>
</div>
<span class="text-xs font-black text-streak-700 bg-amber-100 border border-amber-300 px-3 py-1 rounded-full">
              {{ $landing('🔥 12 day streak, best 20') }}
            </span>
</div>
<!-- Calendar Days Grid -->
<div class="grid grid-cols-7 gap-2 text-center text-xs font-bold text-[#757264] mb-2">
<span class="">{{ $landing('Mo') }}</span><span class="">{{ $landing('Tu') }}</span><span class="">{{ $landing('We') }}</span><span class="">{{ $landing('Th') }}</span><span class="">{{ $landing('Fr') }}</span><span class="">{{ $landing('Sa') }}</span><span class="">{{ $landing('Su') }}</span>
</div>
<div class="grid grid-cols-7 gap-2 text-center text-xs font-black">
<div class="p-2 text-[#b3ac9b]">29</div>
<div class="p-2 text-[#b3ac9b]">30</div>
<div class="p-2 rounded-xl bg-brand-100 text-brand-800 border border-brand-200">1</div>
<div class="p-2 rounded-xl bg-brand-100 text-brand-800 border border-brand-200">2</div>
<div class="p-2 rounded-xl bg-brand-100 text-brand-800 border border-brand-200">3</div>
<div class="p-2 rounded-xl bg-[#FAF8F5] text-[#787364]">4</div>
<div class="p-2 rounded-xl bg-brand-100 text-brand-800 border border-brand-200">5</div>
<div class="p-2 rounded-xl bg-brand-100 text-brand-800 border border-brand-200">6</div>
<div class="p-2 rounded-xl bg-brand-100 text-brand-800 border border-brand-200">7</div>
<div class="p-2 rounded-xl bg-brand-100 text-brand-800 border border-brand-200">8</div>
<div class="p-2 rounded-xl bg-brand-100 text-brand-800 border border-brand-200">9</div>
<div class="p-2 rounded-xl bg-brand-100 text-brand-800 border border-brand-200">10</div>
<div class="p-2 rounded-xl bg-brand-100 text-brand-800 border border-brand-200">11</div>
<!-- Today: highlighted -->
<div class="p-2 rounded-xl bg-brand-500 text-white border-2 border-brand-600 shadow-sm">12</div>
<div class="p-2 rounded-xl bg-[#FAF8F5] text-[#787364]">13</div>
<div class="p-2 rounded-xl bg-[#FAF8F5] text-[#787364]">14</div>
<div class="p-2 rounded-xl bg-[#FAF8F5] text-[#787364]">15</div>
<div class="p-2 rounded-xl bg-[#FAF8F5] text-[#787364]">16</div>
<div class="p-2 rounded-xl bg-[#FAF8F5] text-[#787364]">17</div>
<div class="p-2 rounded-xl bg-[#FAF8F5] text-[#787364]">18</div>
<div class="p-2 rounded-xl bg-[#FAF8F5] text-[#787364]">19</div>
</div>
</div>
</div>
<!-- Right Side: 3 Points -->
<div class="lg:col-span-5 space-y-6">
<div class="flex items-start gap-4">
<div class="w-10 h-10 rounded-xl bg-white border border-[#ded5c2] flex items-center justify-center shrink-0">
<span class="material-symbols-outlined text-brand-600 font-bold text-xl">circle</span>
</div>
<div>
<h3 class="text-base font-black text-[#22221b] mb-1">{{ $landing('A circle for every day you show up.') }}</h3>
<p class="text-xs font-bold text-[#686558] leading-relaxed">{{ $landing('Fill your month with clear green badges simply by publishing or writing a private reflection.') }}</p>
</div>
</div>
<div class="flex items-start gap-4">
<div class="w-10 h-10 rounded-xl bg-white border border-[#ded5c2] flex items-center justify-center shrink-0">
<span class="material-symbols-outlined text-streak-600 font-bold text-xl">local_fire_department</span>
</div>
<div>
<h3 class="text-base font-black text-[#22221b] mb-1">{{ $landing('Streaks that match your goal, in days or in weeks.') }}</h3>
<p class="text-xs font-bold text-[#686558] leading-relaxed">{{ $landing('Count unbroken consecutive days, or flexible weekly commitments with customizable thresholds.') }}</p>
</div>
</div>
<div class="flex items-start gap-4">
<div class="w-10 h-10 rounded-xl bg-white border border-[#ded5c2] flex items-center justify-center shrink-0">
<span class="material-symbols-outlined text-[#787364] font-bold text-xl">lock</span>
</div>
<div>
<h3 class="text-base font-black text-[#22221b] mb-1">{{ $landing('Public or private, you decide.') }}</h3>
<p class="text-xs font-bold text-[#686558] leading-relaxed">{{ $landing('Keep personal records completely discreet, or toggle them public to cheer on friends and get cheered back.') }}</p>
</div>
</div>
</div>
</div>
</div>
</section>
<!-- SECTION 6: COMMUNITY -->
<section class="py-24 bg-[#FAF8F5] border-b border-[#ECE6D9]" id="community-feed">
<div class="max-w-6xl mx-auto px-6">
<div class="text-center max-w-xl mx-auto mb-16"><h2 class="text-3xl md:text-5xl font-black text-[#22221b] mb-4 tracking-tight leading-tight">{{ $landing('The') }} <span class="text-brand-600">{{ $landing('Community.') }}</span></h2><p class="text-base md:text-lg font-bold text-[#686354] leading-relaxed">{{ $landing('Follow friends and cheer streaks together.') }}</p></div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
<!-- Post 1: Coding -->
<div class="tactile-card-lg p-6 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-6 border-b-[#ded5bf] flex flex-col justify-between">
<div>
<div class="flex items-center justify-between mb-4">
<div class="flex items-center gap-2.5">
<div class="w-9 h-9 rounded-full bg-blue-100 text-blue-900 border border-blue-200 flex items-center justify-center font-black text-xs">AD</div>
<div>
<div class="text-xs font-black text-[#22221b]">Ahmad</div>
<div class="text-[10px] font-bold text-[#757264]">@ahmad_dev</div>
</div>
</div>
<span class="px-3 py-1 rounded-full bg-brand-50 text-brand-700 border border-brand-200 text-xs font-black">{{ $landing('Follow') }}</span>
</div>
<div class="flex items-center justify-between mb-2">
<span class="text-xs font-extrabold text-[#22221b]">{{ $landing('Learn Flutter in 3 Months') }}</span>
<span class="text-[10px] font-black text-streak-700 bg-amber-100 border border-amber-300 px-2 py-0.5 rounded-full">{{ $landing('Day 42') }}</span>
</div>
<p class="text-xs font-bold text-[#444238] leading-relaxed mb-4">
            {{ $landing('"Completed the backend REST integration today. Offline caching with Hive is blazing fast!"') }}
          </p>
<!-- Code Preview Box -->
<div class="p-3 bg-[#FAF8F5] rounded-xl border border-[#ded5c2] text-[11px] font-mono text-[#525046] mb-4">
<code>await box.put('streak', 42);</code>
</div>
</div>
<div class="pt-3 border-t border-[#f0ebd9] flex items-center justify-between text-xs font-bold text-[#757264]">
<span class="flex items-center gap-1">{{ $landing('👏 18 cheers') }}</span>
<span class="flex items-center gap-1">{{ $landing('💬 5 comments') }}</span>
</div>
</div>
<!-- Post 2: Fitness -->
<div class="tactile-card-lg p-6 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-6 border-b-[#ded5bf] flex flex-col justify-between">
<div>
<div class="flex items-center justify-between mb-4">
<div class="flex items-center gap-2.5">
<div class="w-9 h-9 rounded-full bg-emerald-100 text-brand-800 border border-emerald-200 flex items-center justify-center font-black text-xs">SR</div>
<div>
<div class="text-xs font-black text-[#22221b]">Sara</div>
<div class="text-[10px] font-bold text-[#757264]">@sara_runs</div>
</div>
</div>
<span class="px-3 py-1 rounded-full bg-brand-50 text-brand-700 border border-brand-200 text-xs font-black">{{ $landing('Follow') }}</span>
</div>
<div class="flex items-center justify-between mb-2">
<span class="text-xs font-extrabold text-[#22221b]">{{ $landing('Break my 5K record') }}</span>
<span class="text-[10px] font-black text-streak-700 bg-amber-100 border border-amber-300 px-2 py-0.5 rounded-full">{{ $landing('Day 18') }}</span>
</div>
<p class="text-xs font-bold text-[#444238] leading-relaxed mb-4">
            {{ $landing('"Paced at 4:48/km on the morning trail. Shaved 12 seconds off my split without feeling exhausted!"') }}
          </p>
<!-- Route preview box -->
<div class="p-3 bg-[#FAF8F5] rounded-xl border border-[#ded5c2] flex items-center justify-between text-xs font-bold text-[#525046] mb-4">
<span class="flex items-center gap-1.5">{{ $landing('📍 Coastal Park Loop') }}</span>
<span class="text-brand-700 font-black">{{ $landing('5.02 km') }}</span>
</div>
</div>
<div class="pt-3 border-t border-[#f0ebd9] flex items-center justify-between text-xs font-bold text-[#757264]">
<span class="flex items-center gap-1">{{ $landing('👏 34 cheers') }}</span>
<span class="flex items-center gap-1">{{ $landing('💬 8 comments') }}</span>
</div>
</div>
<!-- Post 3: Language -->
<div class="tactile-card-lg p-6 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-6 border-b-[#ded5bf] flex flex-col justify-between">
<div>
<div class="flex items-center justify-between mb-4">
<div class="flex items-center gap-2.5">
<div class="w-9 h-9 rounded-full bg-amber-100 text-amber-900 border border-amber-200 flex items-center justify-center font-black text-xs">OR</div>
<div>
<div class="text-xs font-black text-[#22221b]">Omar</div>
<div class="text-[10px] font-bold text-[#757264]">@omar_reads</div>
</div>
</div>
<span class="px-3 py-1 rounded-full bg-brand-50 text-brand-700 border border-brand-200 text-xs font-black">{{ $landing('Follow') }}</span>
</div>
<div class="flex items-center justify-between mb-2">
<span class="text-xs font-extrabold text-[#22221b]">{{ $landing('Daily English Practice') }}</span>
<span class="text-[10px] font-black text-streak-700 bg-amber-100 border border-amber-300 px-2 py-0.5 rounded-full">{{ $landing('Day 28') }}</span>
</div>
<p class="text-xs font-bold text-[#444238] leading-relaxed mb-4">
            {{ $landing('"Read an essay on cognitive ergonomics and wrote 300 words summarizing the main framework."') }}
          </p>
<!-- Study notes box -->
<div class="p-3 bg-[#FAF8F5] rounded-xl border border-[#ded5c2] text-xs font-bold text-[#525046] flex items-center justify-between mb-4">
<span class="flex items-center gap-1.5">{{ $landing('📝 12 new vocabulary cards') }}</span>
<span class="text-brand-700 font-black">{{ $landing('30 mins') }}</span>
</div>
</div>
<div class="pt-3 border-t border-[#f0ebd9] flex items-center justify-between text-xs font-bold text-[#757264]">
<span class="flex items-center gap-1">{{ $landing('👏 21 cheers') }}</span>
<span class="flex items-center gap-1">{{ $landing('💬 3 comments') }}</span>
</div>
</div>
</div>
</div>
</section>
<!-- SECTION 7: SMALL HELPERS -->
<!-- SECTION 8: PRICING AND FAQ -->
<section class="py-24 border-b border-[#ECE6D9] bg-[#F6F3EC]" id="pricing-faq">
<div class="max-w-4xl mx-auto px-6">
<div class="text-center max-w-xl mx-auto mb-12"><h2 class="text-3xl md:text-5xl font-black text-[#22221b] mb-4 tracking-tight leading-tight">{{ $landing('Simple') }} <span class="text-brand-600">{{ $landing('pricing.') }}</span></h2><p class="text-base md:text-lg font-bold text-[#686354] leading-relaxed">{{ $landing('Free forever. Upgrade when you need more.') }}</p></div>
<!-- Toggle Pill -->
<div class="flex items-center justify-center gap-3 mb-12">
<div class="inline-flex items-center bg-[#ede7d8] rounded-full p-1 border border-[#dfd7c4]">
<span class="px-4 py-1.5 rounded-full text-xs font-black bg-white text-[#2b2b24] shadow-sm border border-[#ded5c2]">{{ $landing('Monthly') }}</span>
<span class="px-4 py-1.5 rounded-full text-xs font-black text-[#757264] flex items-center gap-1">
<span class="">{{ $landing('Yearly') }}</span>
<span class="text-[10px] font-black text-brand-700 bg-brand-100 px-1.5 py-0.5 rounded-full">{{ $landing('Save 20%') }}</span>
</span>
</div>
</div>
<!-- Pricing Cards Grid -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-8">
<!-- Free Plan -->
<div class="tactile-card-lg p-8 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-6 border-b-[#ded5bf] flex flex-col justify-between">
<div>
<div class="text-xs font-black text-[#757264] uppercase tracking-wider mb-2">{{ $landing('Starter') }}</div>
<h3 class="text-2xl font-black text-[#22221b] mb-4">{{ $landing('Free') }}</h3>
<div class="flex items-baseline gap-1 mb-6">
<span class="text-4xl font-black text-[#22221b]">$0</span>
<span class="text-xs font-bold text-[#757264]">{{ $landing('/ month') }}</span>
</div>
<ul class="space-y-3 text-xs font-bold text-[#444238] mb-8">
<li class="flex items-center gap-2"><span class="text-brand-600 font-black">✓</span> {{ $landing('Unlimited trackers &amp; entries') }}</li>
<li class="flex items-center gap-2"><span class="text-brand-600 font-black">✓</span> {{ $landing('Daily &amp; flexible streak calendars') }}</li>
<li class="flex items-center gap-2"><span class="text-brand-600 font-black">✓</span> {{ $landing('Community follow &amp; cheers') }}</li>
<li class="flex items-center gap-2"><span class="text-brand-600 font-black">✓</span> {{ $landing('Limited helper usage') }}</li>
</ul>
</div>
<a class="btn-tactile-white font-black py-3 rounded-full text-center text-xs w-full block" href="{{ route('pages.register') }}">
          {{ $landing('Get Started Free') }}
        </a>
</div>
<!-- Premium Plan (Highlighted) -->
<div class="tactile-card-lg p-8 bg-white rounded-2xl border-2 border-brand-500 border-b-6 border-b-brand-700 flex flex-col justify-between relative shadow-md">
<div class="absolute -top-3 right-6 bg-brand-500 text-white text-[10px] font-black uppercase px-3 py-0.5 rounded-full">
          {{ $landing('Recommended') }}
        </div>
<div>
<div class="text-xs font-black text-brand-700 uppercase tracking-wider mb-2">{{ $landing('Pro Creator') }}</div>
<h3 class="text-2xl font-black text-[#22221b] mb-4">{{ $landing('Premium') }}</h3>
<div class="flex items-baseline gap-1 mb-6">
<span class="text-4xl font-black text-[#22221b]">{{ $ar ? 'قريبًا' : '$8' }}</span>
<span class="text-xs font-bold text-[#757264]">{{ $landing('/ month') }}</span>
</div>
<ul class="space-y-3 text-xs font-bold text-[#444238] mb-8">
<li class="flex items-center gap-2"><span class="text-brand-600 font-black">✓</span> {{ $landing('Advanced progress analytics') }}</li>
<li class="flex items-center gap-2"><span class="text-brand-600 font-black">✓</span> {{ $landing('Detailed monthly reports') }}</li>
<li class="flex items-center gap-2"><span class="text-brand-600 font-black">✓</span> {{ $landing('Full AI coaching &amp; insights') }}</li>
<li class="flex items-center gap-2"><span class="text-brand-600 font-black">✓</span> {{ $landing('Personalized recommendations') }}</li>
<li class="flex items-center gap-2"><span class="text-brand-600 font-black">✓</span> {{ $landing('More themes &amp; custom styling') }}</li>
</ul>
</div>
<a class="btn-tactile-green font-black py-3 rounded-full text-center text-xs w-full block shadow-md" href="{{ route('pages.register') }}">
          {{ $landing('Upgrade to Premium') }}
        </a>
</div>
</div>
<!-- FAQ Section Accordion -->
</div>
</section><section class="py-24 bg-[#FAF8F5] border-b border-[#ECE6D9]" id="faq"><div class="max-w-4xl mx-auto px-6"><div class="text-center max-w-xl mx-auto mb-16"><h2 class="text-3xl md:text-5xl font-black text-[#22221b] mb-4 tracking-tight leading-tight">{{ $landing('Questions?') }}</h2><p class="text-base md:text-lg font-bold text-[#686354] leading-relaxed">{{ $landing('Quick answers to common questions.') }}</p></div><div class="max-w-3xl mx-auto space-y-4"><div class="tactile-card-lg p-6 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-4 border-b-[#ded5bf] hover:border-brand-300 transition-all"><div class="flex items-center justify-between mb-2"><h3 class="text-base sm:text-lg font-black text-[#22221b] flex items-center gap-2.5"><span class="w-2 h-2 rounded-full bg-brand-500"></span>{{ $landing('Is it free?') }}</h3><span class="w-8 h-8 rounded-full bg-[#FAF8F5] border border-[#ded5c2] flex items-center justify-center text-[#757264]"><span class="material-symbols-outlined text-base font-bold">expand_more</span></span></div><p class="text-xs sm:text-sm font-bold text-[#686558] leading-relaxed pl-4">{{ $landing('Yes, Taqaddomi is free to start with unlimited trackers, entries, and community access.') }}</p></div><div class="tactile-card-lg p-6 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-4 border-b-[#ded5bf] hover:border-brand-300 transition-all"><div class="flex items-center justify-between mb-2"><h3 class="text-base sm:text-lg font-black text-[#22221b] flex items-center gap-2.5"><span class="w-2 h-2 rounded-full bg-brand-500"></span>{{ $landing('Can I keep my trackers private?') }}</h3><span class="w-8 h-8 rounded-full bg-[#FAF8F5] border border-[#ded5c2] flex items-center justify-center text-[#757264]"><span class="material-symbols-outlined text-base font-bold">expand_more</span></span></div><p class="text-xs sm:text-sm font-bold text-[#686558] leading-relaxed pl-4">{{ $landing('Yes, you have full control over privacy on every tracker and entry.') }}</p></div><div class="tactile-card-lg p-6 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-4 border-b-[#ded5bf] hover:border-brand-300 transition-all"><div class="flex items-center justify-between mb-2"><h3 class="text-base sm:text-lg font-black text-[#22221b] flex items-center gap-2.5"><span class="w-2 h-2 rounded-full bg-brand-500"></span>{{ $landing('What happens if I miss a day?') }}</h3><span class="w-8 h-8 rounded-full bg-[#FAF8F5] border border-[#ded5c2] flex items-center justify-center text-[#757264]"><span class="material-symbols-outlined text-base font-bold">expand_more</span></span></div><p class="text-xs sm:text-sm font-bold text-[#686558] leading-relaxed pl-4">{{ $landing('The current streak resets, but your best streak and journey history are always saved.') }}</p></div><div class="tactile-card-lg p-6 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-4 border-b-[#ded5bf] hover:border-brand-300 transition-all"><div class="flex items-center justify-between mb-2"><h3 class="text-base sm:text-lg font-black text-[#22221b] flex items-center gap-2.5"><span class="w-2 h-2 rounded-full bg-brand-500"></span>{{ $landing('Is Taqaddomi available in Arabic?') }}</h3><span class="w-8 h-8 rounded-full bg-[#FAF8F5] border border-[#ded5c2] flex items-center justify-center text-[#757264]"><span class="material-symbols-outlined text-base font-bold">expand_more</span></span></div><p class="text-xs sm:text-sm font-bold text-[#686558] leading-relaxed pl-4">{{ $landing('Yes! Taqaddomi is natively bilingual with full Arabic and English support.') }}</p></div></div></div></section>
<!-- SECTION 9: FINAL CALL TO ACTION -->
<section class="py-24 bg-[#FAF8F5]" id="start-cta">
<div class="max-w-4xl mx-auto px-6 text-center">
<div class="tactile-card-xl p-10 sm:p-16 bg-white rounded-2xl border-2 border-[#ebe3d0] border-b-6 border-b-[#ded5bf] flex flex-col items-center"><div class="absolute -top-16 -left-16 w-48 h-48 bg-brand-200/50 rounded-full blur-3xl pointer-events-none animate-pulse-soft"></div>
<div class="absolute -bottom-16 -right-16 w-56 h-56 bg-amber-200/50 rounded-full blur-3xl pointer-events-none animate-float-slow"></div>
<div class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-brand-100 border border-brand-300 text-brand-800 text-xs font-black mb-6 shadow-sm">
<span class="text-base">⚡</span>
<span class="">{{ $landing('Join 12,000+ daily habit makers today') }}</span>
</div>
<h2 class="text-3xl md:text-5xl font-black text-[#22221b] mb-4 tracking-tight relative z-10">{{ $landing('Ready for Day 1?') }}</h2>
<p class="text-base md:text-lg font-bold text-[#686354] max-w-md mx-auto mb-8 relative z-10">{{ $landing('Start your daily consistency today.') }}</p>
<div class="flex flex-col sm:flex-row items-center gap-3 mb-5 relative z-10">
<a class="btn-tactile-green text-base font-black px-10 py-4 rounded-full flex items-center gap-2.5 shadow-xl cursor-pointer" href="{{ route('pages.register') }}">
<span class="">{{ $landing('Start your first tracker') }}</span>
<span class="material-symbols-outlined text-xl font-black">{{ $ar ? 'arrow_back' : 'arrow_forward' }}</span>
</a>
</div>
<div class="flex items-center gap-4 text-xs font-extrabold text-[#787364] relative z-10">
<span class="flex items-center gap-1.5 text-brand-700"><span class="w-2 h-2 rounded-full bg-brand-500"></span> {{ $landing('Free to start') }}</span>
<span class="">•</span>
<span class="">{{ $landing('No credit card required') }}</span>
<span class="">•</span>
<span class="">{{ $landing('Instant setup') }}</span>
</div></div>
</div>
</section></main>
<!-- FOOTER -->
<footer class="bg-white border-t-2 border-[#ece4d2] py-14" dir="{{ $ar ? 'rtl' : 'ltr' }}"><div class="max-w-7xl mx-auto px-6">
<div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-8 pb-10 border-b border-[#ECE6D9]">
<!-- Logo & Name -->
<div>
<div class="flex items-center gap-2 mb-1.5">
<span class="text-xl font-black text-[#22221b]">Taqaddomi&nbsp;</span>
</div>
<p class="text-xs font-bold text-[#757264]">{{ $landing('Tactile Daily Habit &amp; Journey Tracker') }}</p>
</div>
<!-- Link Groups -->
<div class="grid grid-cols-3 gap-10 text-xs">
<div>
<div class="font-black text-[#22221b] uppercase tracking-wider mb-2.5">{{ $landing('Product') }}</div>
<div class="space-y-2 font-bold text-[#686354]">
<div><a class="hover:text-brand-600 transition-colors" href="#how-it-works">{{ $landing('How it works') }}</a></div>
<div><a class="hover:text-brand-600 transition-colors" href="#pricing-faq">{{ $landing('Pricing') }}</a></div>
</div>
</div>
<div>
<div class="font-black text-[#22221b] uppercase tracking-wider mb-2.5">{{ $landing('Company') }}</div>
<div class="space-y-2 font-bold text-[#686354]">
<div><span class="hover:text-brand-600 transition-colors" >{{ $landing('About') }}</span></div>
<div><span class="hover:text-brand-600 transition-colors" >{{ $landing('Contact') }}</span></div>
</div>
</div>
<div>
<div class="font-black text-[#22221b] uppercase tracking-wider mb-2.5">{{ $landing('Legal') }}</div>
<div class="space-y-2 font-bold text-[#686354]">
<div><span class="hover:text-brand-600 transition-colors" >{{ $landing('Privacy') }}</span></div>
<div><span class="hover:text-brand-600 transition-colors" >{{ $landing('Terms') }}</span></div>
</div>
</div>
</div>
<form id="landing-locale-en" method="post" action="{{ route('pages.preferences') }}">@csrf<input type="hidden" name="locale" value="en"><input type="hidden" name="theme" value="{{ $theme }}"></form>
<form id="landing-locale-ar" method="post" action="{{ route('pages.preferences') }}">@csrf<input type="hidden" name="locale" value="ar"><input type="hidden" name="theme" value="{{ $theme }}"></form>
<!-- Language Switcher -->
<div class="flex items-center bg-[#ede7d8] rounded-full p-1 border border-[#dfd7c4]">
<button class="px-3 py-1 rounded-full text-xs font-black bg-white text-[#2b2b24] shadow-sm border border-[#ded5c2]" type="submit" form="landing-locale-en" aria-pressed="{{ $ar ? 'false' : 'true' }}">EN</button>
<button class="px-3 py-1 rounded-full text-xs font-black text-[#757264] hover:text-[#2b2b24] transition-colors" type="submit" form="landing-locale-ar" aria-pressed="{{ $ar ? 'true' : 'false' }}">العربية</button>
</div>
</div>
<div class="pt-8 flex flex-col md:flex-row items-center justify-between text-xs font-bold text-[#8a8676]">
<div class="">{{ $landing('© 2025 Taqaddomi. Built to celebrate daily momentum.') }}</div>
</div>
</div></footer>






</body>
</html>
