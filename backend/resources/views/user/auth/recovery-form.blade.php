@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $title = match ($mode) {
        'forgot' => $t('Forgot password', 'نسيت كلمة المرور'),
        'reset' => $t('Reset password', 'إعادة تعيين كلمة المرور'),
        'verify' => $t('Verify email', 'تأكيد البريد الإلكتروني'),
        default => $t('Change password', 'تغيير كلمة المرور'),
    };
    $intro = match ($mode) {
        'forgot' => $t('Enter your account email to get back to your progress.', 'أدخل بريد حسابك للعودة إلى تقدمك.'),
        'verify' => $t('Confirm your email to take the next step.', 'أكد بريدك الإلكتروني لإكمال الخطوة التالية.'),
        default => $t('Choose a new, secure password for your account.', 'اختر كلمة مرور جديدة وآمنة لحسابك.'),
    };
    $endpoint = ['forgot' => 'forgot-password', 'reset' => 'reset-password', 'verify' => 'verify-email', 'change' => 'change-password'][$mode];
    $submitLabel = $mode === 'verify' ? $t('Confirm email', 'تأكيد البريد') : $t('Submit', 'إرسال');
    $destination = match ($mode) { 'reset' => route('pages.login'), 'change' => route('pages.security'), default => null };
    $passwordForm = in_array($mode, ['reset', 'change']);
    $policy = $t('8–128 characters, with an uppercase letter, lowercase letter, number and special character. Known compromised passwords are rejected.', 'من 8 إلى 128 حرفًا، مع حرف كبير وصغير ورقم ورمز خاص. تُرفض كلمات المرور المعروفة بالتسريب.');
@endphp
<x-user.auth-card :title="$title" :intro="$intro">
    <x-user.action :action="url('/api/v1/user/auth/'.$endpoint)" :label="$submitLabel" :destination="$destination">
        @if(in_array($mode, ['reset', 'verify']))
            <input type="hidden" name="token" value="">
        @endif
        @if($mode === 'verify')<input type="hidden" name="id" value="">@endif
        @if(in_array($mode, ['forgot', 'reset']))
            <x-user.field name="email" :label="$t('Email address', 'البريد الإلكتروني')" type="email" icon="mail" autocomplete="email" :value="is_string(request('email')) ? request('email') : ''" maxlength="254" required />
        @endif
        @if($mode === 'change')
            <x-user.field name="current_password" :label="$t('Current password', 'كلمة المرور الحالية')" type="password" icon="lock" autocomplete="current-password" required />
        @endif
        @if($passwordForm)
            <x-user.field name="password" :label="$t('New password', 'كلمة المرور الجديدة')" type="password" icon="lock" autocomplete="new-password" aria-describedby="recovery-policy" required />
            <x-user.field name="password_confirmation" :label="$t('Confirm password', 'تأكيد كلمة المرور')" type="password" icon="lock" autocomplete="new-password" required />
            <p id="recovery-policy" class="demo-login-note">{{ $policy }}</p>
        @endif
    </x-user.action>
    @if($mode === 'forgot')
        <p class="text-xs text-stone-500 mt-4">{{ $t('If the account is eligible and mail is available, a reset email will be sent. This does not confirm delivery.', 'إذا كان الحساب مؤهلًا وخدمة البريد متاحة فسيتم إرسال رسالة استعادة. لا يؤكد هذا وصول البريد.') }}</p>
    @endif
    <p class="text-sm mt-4"><a class="font-bold text-[#58cc02] hover:text-[#46a302] underline underline-offset-4" href="{{ $mode === 'verify' && auth('web')->check() ? route('pages.dashboard') : ($mode === 'change' ? route('pages.security') : route('pages.login')) }}">{{ $t('Back or request a new link', 'العودة أو طلب رابط جديد') }}</a></p>
</x-user.auth-card>
