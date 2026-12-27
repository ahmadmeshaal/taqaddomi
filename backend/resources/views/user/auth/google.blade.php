@php $ar = app()->isLocale('ar'); @endphp
<x-user.auth-shell :title="$ar ? 'إكمال الحساب' : 'Complete registration'" :register="true">
    <x-user.auth-card :title="$ar ? 'أكمل حسابك' : 'Complete your account'" :intro="$ar ? 'اختر اسم المستخدم وتاريخ الميلاد. يجب ألا يقل عمرك عن 13 عامًا. حسابك خاص افتراضيًا.' : 'Choose your username and date of birth. You must be at least 13. Your account is private by default.'">
        <x-user.action :action="url('/api/v1/user/auth/google/complete')" :label="$ar ? 'إنشاء الحساب' : 'Complete registration'" :destination="route('pages.dashboard')">
            <div class="field">
                <label for="google-email">{{ $ar ? 'البريد الإلكتروني' : 'Email address' }}</label>
                <div class="field-control"><span class="auth-field-icon material-symbols-outlined" aria-hidden="true">mail</span><input id="google-email" value="{{ $email }}" readonly></div>
            </div>
            <x-user.field name="full_name" :label="$ar ? 'الاسم الكامل' : 'Full name'" icon="person" :value="$fullName" maxlength="80" required />
            <x-user.field name="username" :label="$ar ? 'اسم المستخدم' : 'Username'" icon="alternate_email" pattern="[a-zA-Z0-9._]{3,24}" minlength="3" required />
            <x-user.field name="date_of_birth" :label="$ar ? 'تاريخ الميلاد' : 'Date of birth'" icon="calendar_month" type="date" :max="now()->subYears(13)->toDateString()" required />
        </x-user.action>
        <x-slot:footer><a class="font-bold text-[#58cc02] hover:text-[#46a302] underline underline-offset-4" href="{{ route('pages.login') }}">{{ $ar ? 'العودة لتسجيل الدخول' : 'Back to login' }}</a></x-slot:footer>
    </x-user.auth-card>
</x-user.auth-shell>
