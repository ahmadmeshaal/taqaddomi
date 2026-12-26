@php
    $ar = app()->isLocale('ar');
    $name = $profile['full_name'];
    $initial = mb_strtoupper(mb_substr($name, 0, 1));
@endphp
<x-user.app :title="$ar ? 'ملفي الشخصي' : 'My Profile'" current="profile">
<div x-data="{ tab: 'trackers' }">
    <div class="profile-page-heading">
        <div>
            <span class="profile-eyebrow">{{ $ar ? 'مساحتك' : 'YOUR SPACE' }}</span>
            <h1>{{ $ar ? 'ملفي الشخصي' : 'My Profile' }}</h1>
            <p>{{ $ar ? 'تقدمك، مجتمعك، رحلتك.' : 'Your progress, your people, your journey.' }}</p>
        </div>
    </div>

    @if(session('status')) <p role="status" class="profile-feedback">{{ session('status') }}</p> @endif

    <section class="profile-hero">
        <div class="profile-cover" @if($profile['cover_url']) style="background-image: url('{{ $profile['cover_url'] }}')" @endif>
            <button class="cover-change-button" type="button" @click="$refs.images.showModal()"><span class="icon" aria-hidden="true">photo_camera</span>{{ $ar ? 'تغيير الغلاف' : 'Change cover' }}</button>
        </div>
        <div class="profile-hero-body">
            <div class="profile-avatar-wrap">
                <div class="profile-avatar-large">
                    @if($profile['avatar_url'])<img src="{{ $profile['avatar_url'] }}" alt="">@else{{ $initial }}@endif
                </div>
                <button class="avatar-change-button" type="button" aria-label="{{ $ar ? 'تغيير صورة الملف' : 'Change profile picture' }}" @click="$refs.images.showModal()"><span class="icon" aria-hidden="true">photo_camera</span></button>
            </div>
            <div class="profile-identity">
                <span class="member-label"><span class="icon" aria-hidden="true">person</span>{{ $ar ? 'مساحة شخصية' : 'PERSONAL SPACE' }}</span>
                <h2>{{ $name }}</h2>
                <span class="profile-handle" dir="ltr">{{ '@'.$profile['username'] }}</span>
                @if($profile['bio'] ?? null)<p>{{ $profile['bio'] }}</p>@endif
            </div>
            <button class="btn-tactile-white edit-profile-button" type="button" @click="$refs.editor.showModal()"><span class="icon" aria-hidden="true">edit</span>{{ $ar ? 'تعديل الملف' : 'Edit Profile' }}</button>
        </div>
    </section>

    <section class="profile-stats" aria-label="{{ $ar ? 'إحصاءات غير متاحة بعد' : 'Statistics not available yet' }}">
        @foreach([['track_changes', 'المتتبعات', 'Trackers'], ['edit_note', 'الإدخالات', 'Entries'], ['public', 'منشورات المجتمع', 'Community posts'], ['person_add', 'المتابَعون', 'Following'], ['groups', 'المتابِعون', 'Followers']] as [$icon, $arLabel, $en])
            <article class="profile-stat">
                <span class="stat-icon icon" aria-hidden="true">{{ $icon }}</span>
                <div><strong aria-label="{{ $ar ? 'غير متاح' : 'Unavailable' }}">—</strong><small>{{ $ar ? $arLabel : $en }}</small></div>
            </article>
        @endforeach
    </section>

    <div class="profile-columns">
        <section class="profile-panel social-panel">
            <div class="profile-panel-heading">
                <div>
                    <span class="profile-eyebrow">{{ $ar ? 'مساحتك' : 'YOUR SPACE' }}</span>
                    <h2>{{ $ar ? 'حول الملف' : 'Profile details' }}</h2>
                </div>
            </div>
            <div class="social-tabs" role="tablist" aria-label="{{ $ar ? 'أقسام الملف' : 'Profile sections' }}">
                @foreach(['trackers' => [$ar ? 'المتتبعات' : 'Trackers'], 'posts' => [$ar ? 'المنشورات' : 'Posts'], 'about' => [$ar ? 'حول' : 'About']] as $value => [$label])
                    <button class="social-tab" type="button" role="tab" :class="tab === '{{ $value }}' && 'is-active'" :aria-selected="(tab === '{{ $value }}').toString()" @click="tab = '{{ $value }}'">{{ $label }}</button>
                @endforeach
            </div>
            <div class="people-list" role="tabpanel">
                <div x-show="tab === 'trackers'">
                    <p class="people-empty">{{ $ar ? 'تُعرض متتبعاتك في صفحة المتتبعات.' : 'Your trackers are listed on the My Trackers page.' }} <a href="{{ route('pages.trackers') }}">{{ $ar ? 'المتتبعات' : 'View trackers' }}</a></p>
                </div>
                <div x-show="tab === 'posts'" x-cloak>
                    <p class="people-empty">{{ $ar ? 'ستتوفر هذه الميزة في تحديث قادم.' : 'This feature will be available in a future update.' }}</p>
                </div>
                <div x-show="tab === 'about'" x-cloak class="profile-about">
                    @foreach([$profile['occupation'] ?? null, $profile['country'] ?? null, $profile['city'] ?? null] as $value)
                        @if($value)<p>{{ $value }}</p>@endif
                    @endforeach
                    @foreach($profile['external_links'] ?? [] as $link)
                        <p><a href="{{ $link }}" target="_blank" rel="noopener noreferrer nofollow">{{ $link }}</a></p>
                    @endforeach
                    @foreach($profile['interests'] ?? [] as $interest)
                        <span class="interest-chip">{{ $ar ? $interest['name_ar'] : $interest['name_en'] }}</span>
                    @endforeach
                    @unless(($profile['occupation'] ?? null) || ($profile['country'] ?? null) || ($profile['city'] ?? null) || ($profile['external_links'] ?? []) || ($profile['interests'] ?? []))
                        <p class="people-empty">{{ $ar ? 'لم تُشارك تفاصيل إضافية.' : 'No additional details shared.' }}</p>
                    @endunless
                </div>
            </div>
        </section>

        <section class="profile-panel progress-panel">
            <div class="profile-panel-heading">
                <div>
                    <span class="profile-eyebrow">{{ $ar ? 'استمر بالتقدم' : 'KEEP SHOWING UP' }}</span>
                    <h2>{{ $ar ? 'تقدمك' : 'Your progress' }}</h2>
                </div>
                <a href="{{ route('pages.trackers') }}">{{ $ar ? 'المتتبعات' : 'View trackers' }} <span class="icon" aria-hidden="true">arrow_forward</span></a>
            </div>
            <div class="progress-summary">
                <span class="progress-summary-icon icon" aria-hidden="true">track_changes</span>
                <div>
                    <strong>{{ $ar ? 'بيانات التقدم غير متاحة بعد' : 'Progress data is not available yet' }}</strong>
                    <p>{{ $ar ? 'ستظهر هنا عند توفر الميزة.' : 'Your progress will appear here when tracking is available.' }}</p>
                </div>
            </div>
        </section>
    </div>

    <section class="profile-panel activity-panel">
        <div class="profile-panel-heading">
            <div>
                <span class="profile-eyebrow">{{ $ar ? 'الخطوات الصغيرة تصنع الفرق' : 'LITTLE STEPS ADD UP' }}</span>
                <h2>{{ $ar ? 'النشاط الأخير' : 'Recent activity' }}</h2>
            </div>
        </div>
        <p class="activity-empty">{{ $ar ? 'النشاط غير متاح بعد.' : 'Activity is not available yet.' }}</p>
    </section>

    <dialog x-ref="editor" class="profile-editor-dialog" aria-labelledby="profile-editor-title">
        <div class="editor-heading">
            <h2 id="profile-editor-title">{{ $ar ? 'تعديل الملف' : 'Edit Profile' }}</h2>
            <button type="button" class="editor-close" aria-label="{{ $ar ? 'إغلاق' : 'Close' }}" @click="$refs.editor.close()">×</button>
        </div>
        <x-user.action :action="url('/api/v1/user/me/profile')" method="PATCH" :destination="route('pages.profile')" :label="$ar ? 'حفظ الملف' : 'Save Profile'">
            <x-user.field name="full_name" :label="$ar ? 'الاسم الكامل' : 'Full Name'" :value="$profile['full_name']" maxlength="50" required />
            <label>{{ $ar ? 'نبذة عنك' : 'About you' }}
                <textarea name="bio" rows="3" maxlength="180" placeholder="{{ $ar ? 'ما الذي تسعى إليه؟' : 'What are you working towards?' }}">{{ $profile['bio'] ?? '' }}</textarea>
            </label>
            <x-user.field name="occupation" :label="$ar ? 'المهنة' : 'Occupation'" :value="$profile['occupation'] ?? null" />
            <x-user.field name="country" :label="$ar ? 'الدولة' : 'Country'" :value="$profile['country'] ?? null" />
            <x-user.field name="city" :label="$ar ? 'المدينة' : 'City'" :value="$profile['city'] ?? null" />
        </x-user.action>
    </dialog>

    <dialog x-ref="images" class="profile-editor-dialog" aria-labelledby="profile-images-title">
        <div class="editor-heading">
            <h2 id="profile-images-title">{{ $ar ? 'الصورة والغلاف' : 'Photos' }}</h2>
            <button type="button" class="editor-close" aria-label="{{ $ar ? 'إغلاق' : 'Close' }}" @click="$refs.images.close()">×</button>
        </div>
        @foreach(['avatar' => [$ar ? 'صورة الملف' : 'Profile picture', $ar ? 'تغيير صورة الملف' : 'Change profile picture'], 'cover' => [$ar ? 'الغلاف' : 'Cover image', $ar ? 'تغيير الغلاف' : 'Change cover']] as $kind => [$label, $action])
            <x-user.action :action="url('/api/v1/user/me/images/'.$kind)" :destination="route('pages.profile')" :label="$action">
                <label>{{ $label }}
                    <input type="file" name="image" accept="image/png,image/jpeg,image/webp" required>
                </label>
            </x-user.action>
            @if($profile[$kind.'_url'])
                <x-user.action :action="url('/api/v1/user/me/images/'.$kind)" method="DELETE" :destination="route('pages.profile')" :label="$ar ? 'إزالة '.$label : 'Remove '.strtolower($label)" />
            @endif
        @endforeach
    </dialog>
</div>
</x-user.app>
