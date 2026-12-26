@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $theme = session('user_theme', 'system');
    $nextTheme = ['light' => 'dark', 'dark' => 'system', 'system' => 'light'][$theme] ?? 'light';
        $labels = [
        'full_name' => $t('Full Name', 'الاسم الكامل'), 'username' => $t('Username', 'اسم المستخدم'),
        'email' => $t('Email address', 'البريد الإلكتروني'), 'identity' => $t('Email or username', 'البريد الإلكتروني أو اسم المستخدم'),
        'date_of_birth' => $t('Date of birth', 'تاريخ الميلاد'), 'password' => $t('Password', 'كلمة المرور'),
        'password_confirmation' => $t('Confirm Password', 'تأكيد كلمة المرور'),
    ];
    $inputs = $register ? ['full_name', 'username', 'email', 'date_of_birth', 'password', 'password_confirmation'] : ['identity', 'password'];
    $icons = ['full_name' => 'person', 'username' => 'alternate_email', 'email' => 'mail', 'identity' => 'mail', 'date_of_birth' => 'calendar_month', 'password' => 'lock', 'password_confirmation' => 'lock'];
    $autocomplete = ['full_name' => 'name', 'username' => 'username', 'email' => 'email', 'identity' => 'username', 'date_of_birth' => 'bday', 'password' => $register ? 'new-password' : 'current-password', 'password_confirmation' => 'new-password'];
    $placeholders = ['full_name' => 'Alex Morgan', 'email' => 'name@example.com', 'identity' => 'name@example.com', 'password' => $t('At least 8 characters', '8 أحرف على الأقل'), 'password_confirmation' => $t('Re-enter your password', 'أعد إدخال كلمة المرور')];
    $title = $register ? $t('Create an account', 'إنشاء حساب') : $t('Welcome back', 'مرحبًا بعودتك');
    $submit = $register ? $t('Create Account', 'إنشاء حساب') : $t('Log in', 'تسجيل الدخول');
    $invalid = $t('Please check your details and try again.', 'تحقق من بياناتك وحاول مجددًا.');
    $checkFields = $t('Check the required fields, password requirements and confirmation.', 'راجع الحقول المطلوبة وشروط كلمة المرور وتأكيدها.');
@endphp
<x-user.auth-shell :title="$title" :register="$register" :next-theme="$nextTheme">
<div class="auth-card-wrap" data-resume-session>
  <section class="auth-card bg-white rounded-3xl border border-[#ECE6D9] shadow-[0_4px_24px_rgba(0,0,0,0.03)]">
    <div class="{{ $register ? 'auth-card-heading ' : '' }}text-center mb-6">
      <h1 class="text-2xl sm:text-3xl font-extrabold text-stone-900 tracking-tight">{{ $title }}</h1>
      <p class="text-sm sm:text-base text-stone-500 font-medium mt-1.5">{{ $register ? $t('Start building daily habits that stick.', 'ابدأ بناء عادات يومية تدوم.') : $t('Log in to keep your momentum burning.', 'سجّل الدخول لتحافظ على حماسك وتقدمك.') }}</p>
    </div>

    <x-user.google-button :register="$register" />

    <form method="post" action="{{ route($register ? 'pages.register.submit' : 'pages.login.submit') }}" class="{{ $register ? 'auth-signup-form ' : '' }}flex flex-col gap-4"
          x-data="{ busy: false }" @submit="busy = true">
      @csrf
      <p class="demo-login-note" role="note">{{ $register ? $t('Your account is private by default.', 'حسابك خاص افتراضيًا.') : $t('Use your email or username to log in securely.', 'استخدم بريدك الإلكتروني أو اسم المستخدم للدخول.') }}</p>
      @if($errors->any())
        <p role="alert" class="user-form-error">{{ $invalid }}
          @unless($register)<a href="{{ route('pages.recover') }}">{{ $t('Reactivate or cancel deletion', 'إعادة التفعيل أو إلغاء الحذف') }}</a>@endunless</p>
      @endif

      @foreach($inputs as $name)
        @php $secret = str_contains($name, 'password'); @endphp
        <div class="{{ $register ? '' : 'flex flex-col gap-1.5' }}" x-data="{ visible: false }">
          <div @class(['flex items-center justify-between' => ! $register])>
            <label class="text-xs font-bold text-stone-700{{ $register ? ' mb-1.5' : '' }}" for="user-{{ $name }}">{{ $labels[$name] }}</label>
            @if(! $register && $name === 'password')<a class="text-xs font-bold text-[#58cc02] hover:text-[#46a302] transition-colors" href="{{ route('pages.forgot') }}">{{ $t('Forgot password?', 'نسيت كلمة المرور؟') }}</a>@endif
          </div>
          <div class="auth-field relative flex items-center">
            <span aria-hidden="true" class="auth-field-icon material-symbols-outlined absolute left-3.5 text-stone-400 text-[20px] pointer-events-none">{{ $icons[$name] }}</span>
            <input class="w-full pl-11 {{ $secret ? 'pr-11' : 'pr-4' }} py-3 rounded-xl bg-[#FCF9F2] border-0 auth-input text-stone-800 placeholder:text-stone-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#58cc02]/20 font-medium text-sm transition-all"
              id="user-{{ $name }}" name="{{ $name }}" required autocomplete="{{ $autocomplete[$name] }}"
              type="{{ $secret ? 'password' : ($name === 'date_of_birth' ? 'date' : ($name === 'email' ? 'email' : 'text')) }}"
              @if($secret) :type="visible ? 'text' : 'password'" @else value="{{ old($name) }}" maxlength="{{ ['full_name' => 80, 'username' => 24][$name] ?? 254 }}" @endif
              @isset($placeholders[$name]) placeholder="{{ $placeholders[$name] }}" @endisset
              @if($name === 'full_name') minlength="2" @endif
              @if($name === 'username') minlength="3" pattern="[a-zA-Z0-9._]{3,24}" @endif
              @if($name === 'date_of_birth') max="{{ now()->subYears(13)->toDateString() }}" @endif
              aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
              @if($errors->has($name)) aria-describedby="user-{{ $name }}-error" @elseif($register && $name === 'password') aria-describedby="user-password-policy" @endif>
            @if($secret)
              <button type="button" class="password-toggle absolute right-3.5 text-stone-400 hover:text-stone-700 transition-colors focus:outline-none cursor-pointer" aria-label="{{ $t('Toggle password visibility', 'إظهار كلمة المرور أو إخفاؤها') }}" @click="visible = !visible" :aria-pressed="visible.toString()"><span class="material-symbols-outlined text-[20px]" x-text="visible ? 'visibility_off' : 'visibility'">visibility</span></button>
            @endif
          </div>
          @error($name)<p id="user-{{ $name }}-error" class="user-form-error">{{ $ar ? $checkFields : $message }}</p>@enderror
        </div>
      @endforeach

      @if($register)
        <p id="user-password-policy" class="demo-login-note">{{ $t('8–128 characters, with an uppercase letter, lowercase letter, number and special character. Known compromised passwords are rejected.', 'من 8 إلى 128 حرفًا، مع حرف كبير وصغير ورقم ورمز خاص. تُرفض كلمات المرور المعروفة بالتسريب.') }}</p>
        <p class="text-xs text-stone-500">{{ $t('You must be at least 13. New accounts are private.', 'يجب ألا يقل عمرك عن 13 عامًا. الحسابات الجديدة خاصة.') }}</p>
        <label class="flex items-center gap-2.5 pt-1 text-sm font-medium text-stone-600"><input type="checkbox" disabled aria-label="{{ $t('Legal documents are not configured yet', 'المستندات القانونية غير متاحة بعد') }}" class="w-5 h-5 rounded-md text-[#58cc02] bg-[#F6F3EC] border-[#ECE6D9] accent-[#58cc02]"><span>@if($ar)أوافق على شروط الخدمة وسياسة الخصوصية @else I agree to the <span class="underline">Terms of Service</span> &amp; <span class="underline">Privacy Policy</span>@endif</span></label>
      @else
        <div class="flex items-center gap-2.5 pt-1">
          <label class="relative flex items-center cursor-pointer shrink-0"><input class="sr-only peer" id="remember" type="checkbox" name="remember" value="1"><span class="w-5 h-5 rounded-lg bg-[#FCF9F2] border border-[#ECE6D9] peer-checked:bg-[#58cc02] peer-checked:border-[#46a302] flex items-center justify-center text-transparent peer-checked:text-white transition-all shadow-xs"><span aria-hidden="true" class="material-symbols-outlined text-[16px] font-bold">check</span></span></label>
          <label class="text-xs text-stone-600 cursor-pointer select-none" for="remember">{{ $t('Remember me for 30 days', 'تذكرني لمدة 30 يومًا') }}</label>
        </div>
      @endif

      <div class="pt-2"><button class="btn-tactile-green w-full py-3.5 px-6 font-bold text-base flex items-center justify-center gap-2 cursor-pointer" type="submit" :disabled="busy"><span x-text="busy ? @js($t('Please wait…', 'يرجى الانتظار…')) : @js($submit)">{{ $submit }}</span><span aria-hidden="true" class="material-symbols-outlined text-[18px]">{{ $ar ? 'arrow_back' : 'arrow_forward' }}</span></button></div>
    </form>

    <div class="{{ $register ? 'mt-8 text-center pt-2' : 'mt-6 pt-4 text-center border-t border-[#ECE6D9]/70' }}">
      <p class="{{ $register ? 'text-sm text-stone-500' : 'text-xs text-stone-500 font-medium' }}"><span>{{ $register ? $t('Already have an account?', 'لديك حساب؟') : $t("Don't have an account?", 'ليس لديك حساب؟') }}</span><a class="{{ $register ? 'font-semibold text-[#46a302] hover:text-[#58cc02] ml-1 transition-colors' : 'font-bold text-[#58cc02] hover:text-[#46a302] underline underline-offset-4 ml-1 transition-colors' }}" href="{{ route($register ? 'pages.login' : 'pages.register') }}">{{ $register ? $t('Log in', 'تسجيل الدخول') : $t('Sign up', 'إنشاء حساب') }}</a></p>
    </div>
  </section>
  @if($register)
    <div class="flex items-center justify-center gap-6 mt-6 text-gray-500 text-sm">
      <div class="flex items-center gap-1.5"><span class="material-symbols-outlined text-[18px] text-[#58cc02]">verified_user</span><span>{{ request()->isSecure() ? 'SSL Encrypted' : $t('Local preview', 'معاينة محلية') }}</span></div><span>•</span>
      <div class="flex items-center gap-1.5"><span class="material-symbols-outlined text-[18px] text-[#58cc02]">sync</span><span>{{ $t('Syncs Across Devices', 'مزامنة عبر الأجهزة') }}</span></div>
    </div>
  @endif
</div>
</x-user.auth-shell>
