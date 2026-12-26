@props(['title', 'intro' => null, 'register' => false])
<div class="auth-card-wrap">
  <section class="auth-card bg-white rounded-3xl border border-[#ECE6D9] shadow-[0_4px_24px_rgba(0,0,0,0.03)]">
    <div class="text-center mb-6">
      <h1 class="text-2xl sm:text-3xl font-extrabold text-stone-900 tracking-tight">{{ $title }}</h1>
      @if($intro)<p class="text-sm sm:text-base text-stone-500 font-medium mt-1.5">{{ $intro }}</p>@endif
    </div>
    {{ $slot }}
    @isset($footer)
      <div class="mt-6 pt-4 text-center border-t border-[#ECE6D9]/70 text-xs text-stone-500 font-medium">{{ $footer }}</div>
    @endisset
  </section>
</div>
