@php $ar = app()->isLocale('ar'); @endphp
<x-user.app :title="$ar ? 'أمان الحساب' : 'Account security'" current="settings">
    <div class="settings-stack security-page">
        <header>
            <span class="profile-eyebrow">{{ $ar ? 'حسابك' : 'YOUR ACCOUNT' }}</span>
            <h1>{{ $ar ? 'أمان الحساب' : 'Account security' }}</h1>
            <p class="text-sm text-stone-500">{{ $ar ? 'طرق الدخول والأجهزة المتصلة بحسابك.' : 'Manage your sign-in methods and devices connected to your account.' }}</p>
        </header>
        <nav class="settings-links"><a href="{{ route('pages.change') }}">{{ $ar ? 'تغيير كلمة المرور' : 'Change password' }}</a></nav>

        <section class="profile-panel">
            <h2>{{ $ar ? 'حساب Google' : 'Google account' }}</h2>
            @if($connected)
                <p>{{ $ar ? 'مرتبط بحسابك.' : 'Connected to your account.' }}</p>
                @if($hasPassword)
                    <x-user.action :action="url('/api/v1/user/auth/google/disconnect')" :label="$ar ? 'إلغاء ربط Google' : 'Disconnect Google'" :destination="route('pages.security')">
                        <x-user.field name="current_password" type="password" :label="$ar ? 'كلمة المرور الحالية' : 'Current password'" autocomplete="current-password" required />
                    </x-user.action>
                @else
                    <p class="text-sm text-stone-500">{{ $ar ? 'Google هو طريقة دخولك الوحيدة. أنشئ كلمة مرور لتتمكن من فصل الربط.' : 'Google is your only sign-in method. Create a password before disconnecting.' }} <a href="{{ route('pages.forgot') }}">{{ $ar ? 'إنشاء كلمة مرور' : 'Set a password' }}</a></p>
                @endif
            @else
                <x-user.action :action="url('/api/v1/user/auth/google/redirect')" :label="$ar ? 'ربط Google' : 'Connect Google'" :google="true">
                    <input type="hidden" name="intent" value="link">
                    <x-user.field name="current_password" type="password" :label="$ar ? 'كلمة المرور الحالية' : 'Current password'" autocomplete="current-password" required />
                </x-user.action>
            @endif
        </section>

        <section class="profile-panel">
            <h2>{{ $ar ? 'الأجهزة النشطة' : 'Active devices' }}</h2>
            <p class="text-xs text-stone-500">{{ $ar ? 'تنتهي الجلسة بعد 24 ساعة من الخمول أو 7 أيام كحد أقصى. تذكّر الدخول متاح لمدة 30 يومًا على هذا الجهاز.' : 'Sessions expire after 24 hours idle or 7 days total. Remember Me lasts 30 days on this device.' }}</p>
            @forelse($devices as $device)
                <article class="today-tracker-row">
                    <div class="today-tracker-copy">
                        <strong>{{ $device['device'] }}@if($device['is_current']) <span>· {{ $ar ? 'هذا الجهاز' : 'This device' }}</span>@endif</strong>
                        <small>{{ $ar ? 'آخر نشاط: ' : 'Last active: ' }}<time>{{ $device['last_active_at'] }}</time> · {{ $ar ? 'تنتهي: ' : 'Expires: ' }}<time>{{ $device['expires_at'] }}</time>@if(!empty($device['remembered'])) · {{ $ar ? 'تذكّر الدخول مفعّل' : 'Remember Me enabled' }}@endif</small>
                    </div>
                    <x-user.action :action="url('/api/v1/user/auth/sessions/'.$device['id'].'/revoke')" :label="$ar ? 'إلغاء الجلسة' : 'Revoke session'" :destination="route('pages.security')" />
                </article>
            @empty
                <p>{{ $ar ? 'لا توجد جلسات نشطة.' : 'No active sessions.' }}</p>
            @endforelse
            @if(count($devices) > 1)
                <x-user.action :action="url('/api/v1/user/auth/sessions/revoke-others')" :label="$ar ? 'إلغاء جميع الجلسات الأخرى' : 'Revoke all other sessions'" :destination="route('pages.security')" />
            @endif
        </section>
    </div>
</x-user.app>
