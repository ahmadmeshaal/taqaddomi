@php $ar = app()->isLocale('ar'); @endphp
<x-user.auth-shell :title="$ar ? 'إكمال الحساب' : 'Complete registration'" :register="true">
    <x-user.auth-card :title="$ar ? 'أكمل حسابك' : 'Complete your account'" :intro="$email">
        <x-user.action :action="url('/api/v1/user/auth/google/complete')" :label="$ar ? 'إنشاء الحساب' : 'Complete registration'" :destination="route('pages.dashboard')">
            <x-user.field name="full_name" :label="$ar ? 'الاسم الكامل' : 'Full name'" :value="$fullName" maxlength="80" required />
            <x-user.field name="username" :label="$ar ? 'اسم المستخدم' : 'Username'" pattern="[a-zA-Z0-9._]{3,24}" minlength="3" required />
            <x-user.field name="date_of_birth" :label="$ar ? 'تاريخ الميلاد' : 'Date of birth'" type="date" :max="now()->subYears(13)->toDateString()" required />
        </x-user.action>
    </x-user.auth-card>
</x-user.auth-shell>
