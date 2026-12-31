@php
    $ar = app()->isLocale('ar');
    $notificationLabels = ['social' => ['الاجتماعي', 'Social'], 'messages' => ['الرسائل', 'Messages'], 'reminders' => ['التذكيرات', 'Reminders'], 'marketing' => ['التسويق', 'Marketing']];
    $privacyLabels = ['bio' => ['النبذة', 'Bio'], 'occupation' => ['المهنة', 'Occupation'], 'country' => ['الدولة', 'Country'], 'city' => ['المدينة', 'City'], 'interests' => ['الاهتمامات', 'Interests'], 'links' => ['الروابط', 'Links']];
    $exportLabels = ['account' => ['الحساب', 'Account'], 'settings' => ['الإعدادات', 'Settings'], 'tracking' => ['المتتبعات', 'Tracking'], 'community' => ['المجتمع', 'Community'], 'messages' => ['الرسائل', 'Messages'], 'ai' => ['الذكاء الاصطناعي', 'AI'], 'transactions' => ['المعاملات', 'Transactions'], 'media' => ['الوسائط', 'Media']];
    $messagingLabels = ['everyone' => ['الجميع', 'Everyone'], 'followers' => ['المتابعون', 'Followers'], 'nobody' => ['لا أحد', 'Nobody']];
@endphp
<x-user.app :title="$ar ? 'إعدادات الحساب' : 'Account Settings'" current="settings">
<div class="settings-stack settings-page">
    <header>
        <span class="profile-eyebrow">{{ $ar ? 'حسابك' : 'YOUR ACCOUNT' }}</span>
        <h1>{{ $ar ? 'إعدادات الحساب' : 'Account Settings' }}</h1>
    </header>
    <nav class="settings-links" aria-label="{{ $ar ? 'روابط الإعدادات' : 'Settings links' }}">
        <a href="{{ route('pages.profile') }}">{{ $ar ? 'ملفي الشخصي' : 'My Profile' }}</a>
        <a href="{{ route('pages.security') }}">{{ $ar ? 'Google والجلسات' : 'Google and sessions' }}</a>
        <a href="{{ route('pages.change') }}">{{ $ar ? 'تغيير كلمة المرور' : 'Change password' }}</a>
        <a href="{{ route('pages.onboarding') }}">{{ $ar ? 'الاهتمامات' : 'Interests' }}</a>
    </nav>
    <p>{{ $ar ? 'لتغيير اسم المستخدم أو تصدير بياناتك أو تغيير حالة الحساب، أدخل كلمة مرورك الحالية أو أكّد هويتك باستخدام Google. تأكيد Google صالح لعملية واحدة.' : 'To change your username, export data or change account status, enter your current password or confirm your identity with Google. Google confirmation is valid for one action.' }}</p>

    <section class="profile-panel">
        <h2>{{ $ar ? 'التفضيلات' : 'Preferences' }}</h2>
        <x-user.action :action="url('/api/v1/user/me/settings')" method="PATCH" :destination="route('pages.settings')" :label="$ar ? 'حفظ التفضيلات' : 'Save preferences'">
            <x-user.field name="timezone" :label="$ar ? 'المنطقة الزمنية' : 'Timezone'" :value="$settings->timezone" required />
            <label>{{ $ar ? 'من يمكنه طلب مراسلتي' : 'Who may request messages' }}
                <select name="messaging_privacy">
                    @foreach($adult ? ['everyone', 'followers', 'nobody'] : ['nobody'] as $value)
                        <option value="{{ $value }}" @selected($settings->messaging_privacy === $value)>{{ $ar ? $messagingLabels[$value][0] : $messagingLabels[$value][1] }}</option>
                    @endforeach
                </select>
            </label>
            <fieldset class="settings-stack">
                <legend>{{ $ar ? 'الإشعارات' : 'Notifications' }}</legend>
                @foreach(['social', 'messages', 'reminders', 'marketing'] as $key)
                    <input type="hidden" name="notification_preferences[{{ $key }}]" value="0">
                    <label class="checkbox-row"><input type="checkbox" name="notification_preferences[{{ $key }}]" value="1" @checked($settings->notification_preferences[$key] ?? false)> {{ $ar ? $notificationLabels[$key][0] : $notificationLabels[$key][1] }}</label>
                @endforeach
            </fieldset>
        </x-user.action>
    </section>

    <section class="profile-panel">
        <h2>{{ $ar ? 'الخصوصية' : 'Privacy' }}</h2>
        <x-user.action :action="url('/api/v1/user/me/profile')" method="PATCH" :destination="route('pages.settings')" :label="$ar ? 'حفظ الخصوصية' : 'Save privacy'">
            <label>{{ $ar ? 'ظهور الحساب' : 'Account visibility' }}
                <select name="account_visibility">
                    <option value="private" @selected(($profile['account_visibility'] ?? 'private') === 'private')>{{ $ar ? 'خاص' : 'Private' }}</option>
                    @if($profile['can_publish_profile'] ?? false)
                        <option value="public" @selected(($profile['account_visibility'] ?? null) === 'public')>{{ $ar ? 'عام' : 'Public' }}</option>
                    @endif
                </select>
            </label>
            <fieldset class="settings-stack">
                <legend>{{ $ar ? 'الحقول الظاهرة في الملف' : 'Visible profile fields' }}</legend>
                @foreach(array_keys($privacyLabels) as $key)
                    <input type="hidden" name="profile_preferences[show_{{ $key }}]" value="0">
                    <label class="checkbox-row"><input type="checkbox" name="profile_preferences[show_{{ $key }}]" value="1" @checked($profile['profile_preferences']['show_'.$key] ?? false)> {{ $ar ? $privacyLabels[$key][0] : $privacyLabels[$key][1] }}</label>
                @endforeach
            </fieldset>
        </x-user.action>
    </section>

    <section class="profile-panel">
        <h2>{{ $ar ? 'اسم المستخدم' : 'Username' }}</h2>
        <x-user.action :action="url('/api/v1/user/me/username')" :destination="route('pages.profile')" :label="$ar ? 'تغيير اسم المستخدم' : 'Change username'">
            <x-user.field name="username" :label="$ar ? 'اسم المستخدم الجديد' : 'New username'" required />
            <x-user.field name="current_password" type="password" :label="$ar ? 'كلمة المرور الحالية' : 'Current password'" autocomplete="current-password" />
        </x-user.action>
    </section>

    <section class="profile-panel">
        <h2>{{ $ar ? 'تأكيد الهوية' : 'Confirm your identity' }}</h2>
        <x-user.action :action="url('/api/v1/user/auth/google/redirect')" :label="$ar ? 'تأكيد باستخدام Google' : 'Confirm with Google'" :google="true">
            <input type="hidden" name="intent" value="prove">
        </x-user.action>
    </section>

    <section class="profile-panel">
        <h2>{{ $ar ? 'تصدير بياناتي مجاناً' : 'Free personal data export' }}</h2>
        <x-user.action :action="url('/api/v1/user/me/exports')" :destination="route('pages.settings')" :label="$ar ? 'طلب التصدير' : 'Request export'">
            @foreach(array_keys($exportLabels) as $key)
                <label class="checkbox-row"><input type="checkbox" name="selection[]" value="{{ $key }}"> {{ $ar ? $exportLabels[$key][0] : $exportLabels[$key][1] }}</label>
            @endforeach
            <x-user.field name="current_password" type="password" :label="$ar ? 'كلمة المرور الحالية' : 'Current password'" autocomplete="current-password" />
        </x-user.action>
        @foreach($exports as $export)
            <p class="export-row">{{ $export->id }} · {{ $export->status }}</p>
            @if($export->status === 'completed' && $export->expires_at?->isFuture())
                <form method="post" action="{{ url('/api/v1/user/me/exports/'.$export->id.'/download') }}" data-user-action data-user-download>@csrf
                    <x-user.field name="current_password" type="password" :label="$ar ? 'كلمة المرور الحالية' : 'Current password'" autocomplete="current-password" />
                    <button class="btn-tactile-white" type="submit">{{ $ar ? 'تنزيل' : 'Download' }}</button>
                    <p role="status" aria-live="polite"></p>
                </form>
            @endif
        @endforeach
    </section>

    <section class="profile-panel">
        <h2>{{ $ar ? 'حالة الحساب' : 'Account lifecycle' }}</h2>
        @foreach(['deactivate' => ['DEACTIVATE', $ar ? 'تعطيل' : 'Deactivate'], 'delete' => ['DELETE', $ar ? 'حذف' : 'Delete']] as $action => [$confirmation, $label])
            <details>
                <summary>{{ $label }}</summary>
                <x-user.action :action="url('/api/v1/user/me/lifecycle')" :label="$label" :destination="route('pages.login')">
                    <input type="hidden" name="action" value="{{ $action }}">
                    <p>{{ $ar ? 'اكتب العبارة التالية للتأكيد:' : 'Type the following confirmation:' }} <strong>{{ $confirmation }}</strong></p>
                    <x-user.field name="confirmation" :label="$ar ? 'التأكيد' : 'Confirmation'" required />
                    <x-user.field name="current_password" type="password" :label="$ar ? 'كلمة المرور الحالية' : 'Current password'" autocomplete="current-password" />
                    <label class="checkbox-row"><input type="checkbox" name="acknowledged" value="1" required> {{ $ar ? 'أفهم أثر ذلك على حسابي.' : 'I understand the effect on my account.' }}</label>
                </x-user.action>
            </details>
        @endforeach
    </section>
</div>
</x-user.app>
