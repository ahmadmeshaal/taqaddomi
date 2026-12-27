@php $ar = app()->isLocale('ar'); $proved = session('user_lifecycle_proof.expires', 0) > now()->timestamp; @endphp
<x-user.auth-shell :title="$ar ? 'استعادة الحساب' : 'Recover account'" :register="false">
    <x-user.auth-card :title="$ar ? 'استعادة وصول الحساب' : 'Restore account access'" :intro="$ar ? 'أكد هويتك ثم اختر إعادة التفعيل أو إلغاء طلب الحذف ضمن المهلة.' : 'Confirm your identity, then explicitly reactivate or cancel deletion within the grace period.'">
        @unless($proved)
            <x-user.action :action="url('/api/v1/user/lifecycle/prove')" :label="$ar ? 'تأكيد الهوية' : 'Confirm identity'" :destination="route('pages.recover')">
                <x-user.field name="identity" :label="$ar ? 'البريد أو اسم المستخدم' : 'Email or username'" icon="mail" autocomplete="username" required />
                <x-user.field name="password" type="password" :label="$ar ? 'كلمة المرور' : 'Password'" icon="lock" autocomplete="current-password" required />
            </x-user.action>
            <div class="mt-4"><x-user.action :action="url('/api/v1/user/auth/google/redirect')" :label="$ar ? 'المتابعة باستخدام Google' : 'Continue with Google'" :google="true"><input type="hidden" name="intent" value="recover"></x-user.action></div>
        @else
            <p class="text-sm text-stone-600 mb-4">{{ $ar ? 'اكتب REACTIVATE لإعادة تفعيل حساب معطّل، أو CANCEL DELETION لإلغاء طلب حذف معلّق.' : 'Type REACTIVATE to reactivate a disabled account, or CANCEL DELETION to cancel a pending deletion.' }}</p>
            <x-user.action :action="url('/api/v1/user/lifecycle/restore')" :label="$ar ? 'تأكيد الاستعادة' : 'Recover account'" :destination="route('pages.login')">
                <x-user.field name="confirmation" :label="$ar ? 'التأكيد' : 'Confirmation'" icon="verified_user" required />
                <label class="checkbox-row"><input type="checkbox" name="reviewed_visibility" value="1" required> {{ $ar ? 'أفهم أن حسابي سيكون خاصًا.' : 'I understand that my account will be private.' }}</label>
            </x-user.action>
        @endunless
        <x-slot:footer><a class="font-bold text-[#58cc02] hover:text-[#46a302] underline underline-offset-4" href="{{ route('pages.login') }}">{{ $ar ? 'العودة لتسجيل الدخول' : 'Back to login' }}</a></x-slot:footer>
    </x-user.auth-card>
</x-user.auth-shell>
