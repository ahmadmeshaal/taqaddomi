@php $ar = app()->isLocale('ar'); @endphp
@if($mode === 'change')
    <x-user.app :title="$ar ? 'تغيير كلمة المرور' : 'Change password'" current="settings">
        @include('user.auth.recovery-form')
    </x-user.app>
@else
    @php
        $pageTitle = match ($mode) {
            'forgot' => $ar ? 'نسيت كلمة المرور' : 'Forgot password',
            'reset' => $ar ? 'إعادة تعيين كلمة المرور' : 'Reset password',
            default => $ar ? 'تأكيد البريد الإلكتروني' : 'Verify email',
        };
    @endphp
    <x-user.auth-shell :title="$pageTitle" :register="false">
        @include('user.auth.recovery-form')
    </x-user.auth-shell>
@endif
