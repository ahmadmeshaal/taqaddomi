@php $ar = app()->isLocale('ar'); @endphp
<x-user.auth-shell :title="$ar ? 'تسجيل Google' : 'Google sign-in'" :register="false">
    <x-user.auth-card :title="$ar ? 'تعذر إكمال تسجيل Google' : 'Google sign-in could not be completed'" :intro="$ar ? 'قد يكون الطلب منتهيًا أو الحساب مرتبطًا بطريقة دخول أخرى.' : 'The request may have expired, or the account is linked to another sign-in method.'">
        <p class="text-center"><a class="font-bold text-[#58cc02] hover:text-[#46a302] underline underline-offset-4" href="{{ route('pages.login') }}">{{ $ar ? 'العودة لتسجيل الدخول' : 'Back to login' }}</a> · <a class="font-bold text-[#58cc02] hover:text-[#46a302] underline underline-offset-4" href="{{ route('pages.recover') }}">{{ $ar ? 'إعادة التفعيل أو إلغاء الحذف' : 'Reactivate or cancel deletion' }}</a></p>
    </x-user.auth-card>
</x-user.auth-shell>
