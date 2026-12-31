@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $name = $profile['full_name'];
@endphp
<div x-data class="profile-content">
    <div class="profile-page-heading">
        <div>
            <span class="profile-eyebrow">{{ $t('YOUR SPACE', 'مساحتك') }}</span>
            <h1>{{ $owner ? $t('My Profile', 'ملفي الشخصي') : $name }}</h1>
            <p>{{ $owner ? $t('Your progress, your people, your journey.', 'تقدمك، مجتمعك، رحلتك.') : $t('Shared progress and profile details.', 'التقدم والتفاصيل التي تمت مشاركتها.') }}</p>
        </div>
    </div>

    @if(session('status')) <p role="status" class="profile-feedback">{{ session('status') }}</p> @endif

    <section class="profile-hero">
        <div class="profile-cover" @if($profile['cover_url']) style="background-image: url('{{ $profile['cover_url'] }}')" @endif>
            @if($owner)
                <button class="cover-change-button" type="button" @click="$refs.images.showModal()"><span class="icon" aria-hidden="true">photo_camera</span>{{ $t('Change cover', 'تغيير الغلاف') }}</button>
            @endif
        </div>
        <div class="profile-hero-body">
            <div class="profile-avatar-wrap">
                <div class="profile-avatar-large">
                    @if($profile['avatar_url'])<img src="{{ $profile['avatar_url'] }}" alt="">@else<span aria-hidden="true">🌱</span>@endif
                </div>
                @if($owner)
                    <button class="avatar-change-button" type="button" aria-label="{{ $t('Change profile picture', 'تغيير صورة الملف') }}" @click="$refs.images.showModal()"><span class="icon" aria-hidden="true">photo_camera</span></button>
                @endif
            </div>
            <div class="profile-identity">
                <span class="member-label"><span class="icon" aria-hidden="true">{{ $owner ? 'verified' : 'person' }}</span>{{ $owner ? $t('PERSONAL SPACE', 'مساحة شخصية') : $t('PUBLIC PROFILE', 'ملف عام') }}</span>
                <h2>{{ $name }}</h2>
                <span class="profile-handle" dir="ltr">{{ '@'.$profile['username'] }}</span>
                @if($profile['bio'] ?? null)<p>{{ $profile['bio'] }}</p>@endif
            </div>
            @if($owner)
                <button class="btn-tactile-white edit-profile-button" type="button" @click="$refs.editor.showModal()"><span class="icon" aria-hidden="true">edit</span>{{ $t('Edit Profile', 'تعديل الملف') }}</button>
            @elseif($canFollow ?? false)
                <x-user.user-follow-actions :target="$profile['username']" :state="$followState" :request-approval="!auth('web')->user()->isAdult()" />
            @endif
        </div>
    </section>

    <section class="profile-stats" aria-label="{{ $t('Profile statistics', 'إحصاءات الملف') }}">
        <article class="profile-stat">
            <span class="stat-icon icon" aria-hidden="true">track_changes</span>
            <div><strong>{{ $stats['trackers'] }}</strong><small>{{ $t('Trackers', 'المتتبعات') }}</small></div>
        </article>
        <article class="profile-stat">
            <span class="stat-icon icon" aria-hidden="true">edit_note</span>
            <div><strong>{{ $stats['entries'] }}</strong><small>{{ $t('Entries', 'الإدخالات') }}</small></div>
        </article>
        <article class="profile-stat">
            <span class="stat-icon icon" aria-hidden="true">public</span>
            <div><strong>{{ $stats['posts'] }}</strong><small>{{ $t('Posts', 'المنشورات') }}</small></div>
        </article>
        @foreach(['following' => ['person_add', 'المتابَعون', 'Following'], 'followers' => ['groups', 'المتابِعون', 'Followers']] as $key => [$icon, $arLabel, $en])
            @if($owner)
                <a class="profile-stat social-stat-link" href="{{ route('pages.relationships', ['section' => $key]) }}">
            @else
                <article class="profile-stat">
            @endif
                <span class="stat-icon icon" aria-hidden="true">{{ $icon }}</span>
                <div><strong>{{ $stats[$key] }}</strong><small>{{ $ar ? $arLabel : $en }}</small></div>
            @if($owner)</a>@else</article>@endif
        @endforeach
    </section>

    <div class="profile-columns">
        <section class="profile-panel social-panel">
            <div class="profile-panel-heading">
                <div>
                    <span class="profile-eyebrow">{{ $t('YOUR SPACE', 'مساحتك') }}</span>
                    <h2>{{ $t('Profile details', 'حول الملف') }}</h2>
                </div>
            </div>
            <nav class="social-tabs post-profile-tabs" aria-label="{{ $t('Profile sections', 'أقسام الملف') }}">
                @foreach(['trackers' => $t('Trackers', 'المتتبعات'), 'posts' => $t('Posts', 'المنشورات'), 'about' => $t('About', 'حول')] as $value => $label)
                    <a @class(['social-tab', 'is-active' => $profileTab === $value]) @if($profileTab === $value) aria-current="page" @endif
                        href="{{ route($owner ? 'pages.profile' : 'pages.public-profile', ($owner ? [] : ['username' => $profile['username']]) + ['tab' => $value]) }}">{{ $label }}</a>
                @endforeach
            </nav>
            <div class="people-list">
                @if($profileTab === 'trackers')
                <div>
                    @if($trackers->isEmpty())
                        <p class="people-empty">{{ $t('No trackers to show.', 'لا توجد متتبعات لعرضها.') }}</p>
                    @else
                        <div class="profile-tracker-list">
                            @foreach($trackers as $tracker)
                                <a class="person-row profile-tracker-row" href="{{ route($owner ? 'pages.tracker' : 'pages.public-tracker', $tracker['id']) }}">
                                    <span class="person-avatar icon" aria-hidden="true">{{ $tracker['type'] === 'habit' ? 'spa' : 'track_changes' }}</span>
                                    <span class="person-copy"><strong>{{ $tracker['title'] }}</strong><small>{{ $tracker['type'] === 'habit' ? $t('Habit', 'عادة') : $t('Journey', 'رحلة') }}@if($tracker['entry_count'] !== null) · {{ $tracker['entry_count'] }} {{ $t('entries', 'إدخالات') }}@endif</small></span>
                                    <span class="icon" aria-hidden="true">{{ $ar ? 'arrow_back' : 'arrow_forward' }}</span>
                                </a>
                            @endforeach
                        </div>
                        @if($trackers->hasPages())
                            <nav class="tracker-pager" aria-label="{{ $t('Pagination', 'الترقيم') }}">
                                @if($trackers->previousPageUrl())<a class="btn-tactile-white" href="{{ $trackers->previousPageUrl() }}">{{ $t('Previous', 'السابق') }}</a>@endif
                                <span>{{ $trackers->currentPage() }} / {{ $trackers->lastPage() }}</span>
                                @if($trackers->nextPageUrl())<a class="btn-tactile-white" href="{{ $trackers->nextPageUrl() }}">{{ $t('Next', 'التالي') }}</a>@endif
                            </nav>
                        @endif
                    @endif
                </div>
                @endif
                @if($posts)
                    <div class="post-list">
                        @if($owner)
                            <div class="post-profile-actions">
                                <a class="btn-tactile-green post-create" href="{{ route('pages.posts.create') }}">{{ $t('Create post', 'إنشاء منشور') }}</a>
                                <a class="btn-tactile-white" href="{{ route('pages.posts.saved') }}">{{ $t('Saved Posts', 'المنشورات المحفوظة') }}</a>
                            </div>
                        @endif
                        @forelse($posts as $post)
                            <x-user.post-card :post="$post" />
                        @empty
                            <p class="people-empty">{{ $t('No posts to show.', 'لا توجد منشورات لعرضها.') }}</p>
                        @endforelse
                        <x-user.social-pagination :pages="$posts" />
                    </div>
                @endif
                @if($profileTab === 'about')
                <div class="profile-about">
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
                        <p class="people-empty">{{ $t('No additional details shared.', 'لم تُشارك تفاصيل إضافية.') }}</p>
                    @endunless
                </div>
                @endif
            </div>
        </section>

        <section class="profile-panel progress-panel">
            <div class="profile-panel-heading">
                <div>
                    <span class="profile-eyebrow">{{ $t('KEEP SHOWING UP', 'استمر بالتقدم') }}</span>
                    <h2>{{ $t('Your progress', 'تقدمك') }}</h2>
                </div>
                @if($owner)
                    <a href="{{ route('pages.trackers') }}">{{ $t('View trackers', 'المتتبعات') }} <span class="icon" aria-hidden="true">{{ $ar ? 'arrow_back' : 'arrow_forward' }}</span></a>
                @endif
            </div>
            <div class="progress-summary">
                <span class="progress-summary-icon icon" aria-hidden="true">emoji_events</span>
                <div>
                    <strong>{{ $stats['trackers'] }} {{ $t('trackers', 'متتبع') }} · {{ $stats['entries'] }} {{ $t('entries', 'إدخال') }}</strong>
                    <p>{{ $owner ? $t('Your active journeys and habits contribute to these totals.', 'تسهم رحلاتك وعاداتك النشطة في هذا المجموع.') : $t('Publicly shared trackers and entries.', 'المتتبعات والإدخالات المشاركة علنًا.') }}</p>
                </div>
            </div>
            <div class="profile-recent-trackers" aria-label="{{ $t('Recent trackers', 'المتتبعات الأخيرة') }}">
                @foreach($trackers->take(3) as $tracker)
                    <div class="recent-tracker">
                        <span class="icon" aria-hidden="true">{{ $tracker['type'] === 'habit' ? 'spa' : 'track_changes' }}</span>
                        <a href="{{ route($owner ? 'pages.tracker' : 'pages.public-tracker', $tracker['id']) }}">{{ $tracker['title'] }}</a>
                        <small>{{ $tracker['type'] === 'habit' ? $t('Habit', 'عادة') : $t('Journey', 'رحلة') }}</small>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    @if($owner)
        <dialog x-ref="editor" class="profile-editor-dialog" aria-labelledby="profile-editor-title">
            <x-user.action :action="url('/api/v1/user/me/profile')" method="PATCH" :destination="route('pages.profile')" :label="$t('Save Profile', 'حفظ الملف')">
                <div class="editor-heading">
                    <div><span class="profile-eyebrow">{{ $t('MAKE IT YOURS', 'اجعله يعبر عنك') }}</span><h2 id="profile-editor-title">{{ $t('Edit Profile', 'تعديل الملف') }}</h2></div>
                    <button type="button" class="editor-close" aria-label="{{ $t('Close', 'إغلاق') }}" @click="$refs.editor.close()">×</button>
                </div>
                <x-user.field name="full_name" :label="$t('Full Name', 'الاسم الكامل')" :value="$profile['full_name']" maxlength="80" required />
                <label>{{ $t('About you', 'نبذة عنك') }}
                    <textarea name="bio" rows="3" maxlength="300" placeholder="{{ $t('What are you working towards?', 'ما الذي تسعى إليه؟') }}">{{ $profile['bio'] ?? '' }}</textarea>
                </label>
                <x-user.field name="occupation" :label="$t('Occupation', 'المهنة')" :value="$profile['occupation'] ?? null" maxlength="80" />
                <x-user.field name="country" :label="$t('Country', 'الدولة')" :value="$profile['country'] ?? null" maxlength="80" />
                <x-user.field name="city" :label="$t('City', 'المدينة')" :value="$profile['city'] ?? null" maxlength="100" />
                @if($profile['can_add_links'] ?? false)
                    <label>{{ $t('External links (up to five, one per line)', 'الروابط الخارجية (خمسة كحد أقصى، رابط في كل سطر)') }}
                        <textarea name="external_links_text" rows="3" dir="ltr">{{ implode("\n", $profile['external_links'] ?? []) }}</textarea>
                    </label>
                @endif
                <button class="btn-tactile-white profile-editor-cancel" type="button" @click="$refs.editor.close()">{{ $t('Cancel', 'إلغاء') }}</button>
            </x-user.action>
        </dialog>

        <dialog x-ref="images" class="profile-editor-dialog" aria-labelledby="profile-images-title">
            <div class="editor-heading">
                <h2 id="profile-images-title">{{ $t('Photos', 'الصورة والغلاف') }}</h2>
                <button type="button" class="editor-close" aria-label="{{ $t('Close', 'إغلاق') }}" @click="$refs.images.close()">×</button>
            </div>
            @foreach(['avatar' => [$t('Profile picture', 'صورة الملف'), $t('Change profile picture', 'تغيير صورة الملف')], 'cover' => [$t('Cover image', 'الغلاف'), $t('Change cover', 'تغيير الغلاف')]] as $kind => [$label, $action])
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
    @endif
</div>
