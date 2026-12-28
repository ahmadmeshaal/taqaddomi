@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $owner = (bool) ($tracker['owner'] ?? false) && auth('web')->check();
    $isHabit = $tracker['type'] === 'habit';
    $archived = (bool) ($tracker['archived'] ?? false);
    $status = $tracker['status'] ?? 'active';
    $category = $tracker['category'] ? ($ar ? $tracker['category']['name_ar'] : $tracker['category']['name_en']) : null;
    $month = $calendar['month'];
    $monthStart = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month);
    $prev = $month > $calendar['minimum_month'] ? $monthStart->subMonth()->format('Y-m') : null;
    $next = $month < $calendar['maximum_month'] ? $monthStart->addMonth()->format('Y-m') : null;
    $dayMap = collect($calendar['days'] ?? [])->keyBy('date');
    $weekdays = $ar ? ['أحد', 'اثنين', 'ثلاثاء', 'أربعاء', 'خميس', 'جمعة', 'سبت'] : ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    $stats = ($isHabit && !empty($habitProgress['statistics'])) ? $habitProgress['statistics'] : ($calendar['statistics'] ?? []);
    $statusStyle = fn ($state) => match ($state) { 'completed' => 'is-done', 'paused' => 'is-paused', 'missed', 'failed' => 'is-missed', default => '' };
    $scheduleText = function (?array $rule) use ($t, $weekdays) {
        if (!$rule) return null;
        return match ($rule['rule_type'] ?? null) {
            'daily' => $t('Daily', 'يومي'),
            'weekdays' => $t('Weekdays', 'أيام محددة') . ': ' . collect($rule['weekdays'] ?? [])->map(fn ($d) => $weekdays[$d] ?? $d)->implode(', '),
            'frequency' => ($rule['target_count'] ?? 1) . ' / ' . (($rule['frequency_period'] ?? 'week') === 'month' ? $t('month', 'شهر') : $t('week', 'أسبوع')),
            default => null,
        };
    };
    $periodStatusLabel = fn ($s) => match ($s) {
        'completed' => $t('Completed', 'مكتمل'),
        'partial' => $t('Partial', 'جزئي'),
        'missed' => $t('Missed', 'فائت'),
        'in_progress' => $t('In progress', 'قيد التقدم'),
        default => $t('Upcoming', 'قادم'),
    };
    $periodUnitLabel = fn ($u) => match ($u) {
        'day' => $t('Today', 'اليوم'),
        'month' => $t('This month', 'هذا الشهر'),
        default => $t('This week', 'هذا الأسبوع'),
    };
@endphp
<div class="trackers-page tracker-detail">
    @if($owner)
        <a class="tracker-back" href="{{ route('pages.trackers') }}"><span class="icon" aria-hidden="true">{{ $ar ? 'arrow_forward' : 'arrow_back' }}</span>{{ $t('Back to My Trackers', 'العودة إلى متتبعاتي') }}</a>
    @endif

    <header class="profile-panel tracker-header">
        <div class="tracker-detail-cover" aria-hidden="true"><span class="icon">{{ $isHabit ? 'spa' : 'track_changes' }}</span></div>
        <div class="tracker-hero-content">
            <span class="profile-eyebrow">{{ $isHabit ? $t('HABIT', 'عادة') : $t('JOURNEY', 'رحلة') }}@if($category) · {{ $category }}@endif</span>
            <h1>{{ $tracker['title'] }}</h1>
            @if($tracker['description'])<p class="text-sm text-stone-600">{{ $tracker['description'] }}</p>@endif
        </div>
        @if($owner)
            <button class="btn-tactile-white tracker-edit-button" type="button" onclick="document.getElementById('edit-tracker').showModal()"><span class="icon" aria-hidden="true">edit</span>{{ $t('Edit Tracker', 'تعديل المتتبع') }}</button>
        @elseif(($trackerFollowed ?? null) !== null)
            <x-user.social-action :route="route('pages.relationships.tracker-change', ['tracker' => $tracker['id'], 'operation' => $trackerFollowed ? 'unfollow' : 'follow'])"
                :label="$trackerFollowed ? $t('Unfollow tracker', 'إلغاء متابعة المتتبع') : $t('Follow tracker', 'متابعة المتتبع')" :primary="!$trackerFollowed" />
        @endif
    </header>
    <section class="profile-panel tracker-information">
        <div class="profile-panel-heading"><div><span class="profile-eyebrow">{{ $t('OVERVIEW', 'نظرة عامة') }}</span><h2>{{ $t('Tracker information', 'معلومات المتتبع') }}</h2></div><span class="icon" aria-hidden="true">info</span></div>
            <div class="tracker-meta">
                <span>{{ $t('Category', 'الفئة') }}: {{ $category ?? $t('None', 'بلا فئة') }}</span>
                <span>{{ $t('Tracking format', 'نوع المتتبع') }}: {{ $isHabit ? $t('Habit', 'عادة') : $t('Journey', 'رحلة') }}</span>
                <span>{{ $t('Visibility', 'الخصوصية') }}: {{ match ($tracker['visibility']) { 'public' => $t('Public', 'عام'), 'members_only' => $t('Members only', 'للأعضاء فقط'), default => $t('Private', 'خاص') } }}</span>
                @if($tracker['start_date'] ?? null)<span>{{ $t('Start date', 'تاريخ البدء') }}: {{ $tracker['start_date'] }}</span>@endif
                <span>{{ $archived ? $t('Archived', 'مؤرشف') : $t(ucfirst($status), $status === 'completed' ? 'مكتمل' : ($status === 'archived' ? 'مؤرشف' : 'نشط')) }}</span>
                @if(! $isHabit && isset($tracker['day']))<span>{{ $t('Day', 'اليوم') }} {{ $tracker['day'] }}</span>@endif
                @if($tracker['target_date'] ?? null)<span>{{ $t('Target date', 'تاريخ الهدف') }}: {{ $tracker['target_date'] }}</span>@endif
                @if($isHabit && ($sched = $scheduleText($tracker['schedule'] ?? null)))<span>{{ $t('Schedule', 'الجدول') }}: {{ $sched }}</span>@endif
                @if($owner && $isHabit && ($pending = $scheduleText($tracker['pending_schedule'] ?? null)))<span>{{ $t('Upcoming schedule', 'الجدول القادم') }}: {{ $pending }} ({{ $tracker['pending_schedule']['effective_from'] ?? '' }})</span>@endif
                @if($tracker['timezone'] ?? $calendar['timezone'] ?? null)<span>{{ $t('Tracker timezone', 'منطقة المتتبع') }}: {{ $tracker['timezone'] ?? $calendar['timezone'] }}</span>@endif
            </div>
            @if(!empty($tracker['tags']))
                <div class="tracker-meta">
                    @foreach($tracker['tags'] as $tag)<span class="interest-chip">#{{ $tag['name'] }}</span>@endforeach
                </div>
            @endif
        @if($owner)
            <div class="tracker-actions">
                @if($isHabit && ($tracker['can_check_in'] ?? false))
                    <form method="post" action="{{ route('pages.check-in', $tracker['id']) }}">
                        @csrf
                        <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <input type="hidden" name="activity_date" value="{{ $calendar['local_today'] }}">
                        <button class="btn-tactile-green" type="submit">{{ $t('Check in today', 'تسجيل اليوم') }}</button>
                    </form>
                @endif
                @if(! $archived && $status === 'active')
                    <a class="btn-tactile-green" href="#add-entry" onclick="document.getElementById('add-entry').showModal(); return false"><span class="icon" aria-hidden="true">add</span>{{ $t('Add entry', 'إضافة تقدم') }}</a>
                @endif
                @foreach(['complete' => [$t('Mark complete', 'تحديد كمكتمل')], 'archive' => [$t('Archive', 'أرشفة')], 'restore' => [$t('Restore', 'استعادة')], 'reopen' => [$t('Reopen', 'إعادة فتح')]] as $action => [$label])
                    @php $available = match ($action) { 'complete' => ! $archived && $status === 'active', 'archive' => ! $archived, 'restore' => $archived, 'reopen' => ! $archived && $status === 'completed', default => false }; @endphp
                    @if($available)
                        <form method="post" action="{{ route('pages.trackers.transition', [$tracker['id'], $action]) }}">@csrf<button class="btn-tactile-white" type="submit">{{ $label }}</button></form>
                    @endif
                @endforeach
            </div>
        @endif
    </section>

    @if($isHabit && !empty($habitProgress))
        <section class="profile-panel habit-progress-panel" aria-labelledby="habit-progress-title">
            <div class="profile-panel-heading">
                <div><span class="profile-eyebrow">{{ $t('HABIT PROGRESS', 'تقدّم العادة') }}</span><h2 id="habit-progress-title">{{ $t('Habit progress', 'تقدّم العادة') }}</h2></div>
            </div>
            @if(($habitProgress['state'] ?? null) === 'paused')
                <p role="status">{{ $t('Habit scoring is paused.', 'التسجيل والحساب متوقفان مؤقتًا.') }}</p>
            @elseif(($habitProgress['state'] ?? null) === 'no_schedule')
                <p>{{ $t('No schedule is effective today.', 'لا يوجد جدول فعّال لهذا اليوم.') }}</p>
            @elseif(!empty($habitProgress['period']))
                @php $period = $habitProgress['period']; @endphp
                <div class="habit-period">
                    <div><strong>{{ $periodUnitLabel($period['unit'] ?? 'week') }}</strong> · {{ $periodStatusLabel($period['status'] ?? '') }}</div>
                    <p>{{ $t('Recorded entries', 'السجلات') }}: <bdi>{{ $period['entries'] }}</bdi></p>
                    @if($period['required_attempts'] !== null)
                        <label>
                            {{ $t('Eligible attempts', 'المحاولات المؤهلة') }}: <bdi>{{ $period['eligible_attempts'] }} / {{ $period['required_attempts'] }}</bdi>
                            <progress max="{{ $period['required_attempts'] }}" value="{{ min($period['eligible_attempts'], $period['required_attempts']) }}"></progress>
                        </label>
                    @endif
                    @if(!empty($period['partial']))<small>{{ $t('Partial period. The full target applies.', 'فترة جزئية. الهدف الكامل ما زال مطلوبًا.') }}</small>@endif
                </div>
            @endif
            @if(!empty($habitProgress['streak']))
                <div class="tracker-stats">
                    <article class="profile-stat">
                        <span class="stat-icon icon" aria-hidden="true">local_fire_department</span>
                        <div><strong>{{ $habitProgress['streak']['current'] }}</strong><small>{{ $t('Current streak', 'السلسلة الحالية') }}</small></div>
                    </article>
                    <article class="profile-stat">
                        <span class="stat-icon icon" aria-hidden="true">emoji_events</span>
                        <div><strong>{{ $habitProgress['streak']['longest'] }}</strong><small>{{ $t('Longest streak', 'أطول سلسلة') }}</small></div>
                    </article>
                </div>
            @endif
        </section>
    @endif

    <section class="profile-panel">
        <div class="profile-panel-heading"><div><span class="profile-eyebrow">{{ $t('STATISTICS', 'الإحصاءات') }}</span><h2>{{ $isHabit ? $t('Habit summary', 'ملخص العادة') : $t('Journey summary', 'ملخص الرحلة') }}</h2></div></div>
        <div class="tracker-stats">
            @foreach([
                [$t('Entries logged', 'الإدخالات المسجّلة'), $stats['entry_count'] ?? null, 'edit_note'],
                [$t('Recorded activity days', 'أيام النشاط'), $stats['activity_days'] ?? null, 'calendar_month'],
                [$t('Recorded duration', 'المدة المسجّلة') . ' (' . $t('min', 'د') . ')', $stats['duration_minutes'] ?? null, 'schedule'],
                [$isHabit ? $t('Eligible attempts', 'المحاولات المؤهلة') : $t('Latest activity', 'آخر نشاط'), $isHabit ? ($stats['eligible_attempts'] ?? null) : ($stats['latest_activity_date'] ?? null), 'trending_up'],
            ] as [$label, $value, $icon])
                <article class="profile-stat">
                    <span class="stat-icon icon" aria-hidden="true">{{ $icon }}</span>
                    <div><strong>{{ $value ?? '—' }}</strong><small>{{ $label }}</small></div>
                </article>
            @endforeach
        </div>
    </section>

    <section class="profile-panel tracker-activity-panel" aria-labelledby="calendar-title">
        <div class="profile-panel-heading">
            <div><span class="profile-eyebrow">{{ $t('DAILY ACTIVITY', 'النشاط اليومي') }}</span><h2 id="calendar-title">{{ $t('Activity Calendar', 'تقويم النشاط') }}</h2></div>
            <nav class="tracker-month-nav" aria-label="{{ $t('Months', 'الأشهر') }}">
                @if($prev)<a class="btn-tactile-white" aria-label="{{ $t('Previous', 'السابق') }}" href="?month={{ $prev }}"><span class="icon" aria-hidden="true">{{ $ar ? 'chevron_right' : 'chevron_left' }}</span></a>@endif
                <strong>{{ $monthStart->translatedFormat('F Y') }}</strong>
                @if($next)<a class="btn-tactile-white" aria-label="{{ $t('Next', 'التالي') }}" href="?month={{ $next }}"><span class="icon" aria-hidden="true">{{ $ar ? 'chevron_left' : 'chevron_right' }}</span></a>@endif
            </nav>
        </div>
        <div class="tracker-calendar" role="grid" aria-label="{{ $monthStart->translatedFormat('F Y') }}">
            @foreach($weekdays as $name)<span class="tracker-calendar-head" role="columnheader">{{ $name }}</span>@endforeach
            @for($blank = 0; $blank < $calendar['first_weekday']; $blank++)<span class="tracker-calendar-cell is-blank" aria-hidden="true"></span>@endfor
            @for($day = 1; $day <= $calendar['days_in_month']; $day++)
                @php
                    $date = $monthStart->day($day)->format('Y-m-d');
                    $cell = $dayMap->get($date);
                    $count = (int) ($cell['entry_count'] ?? 0);
                    $isToday = $date === $calendar['local_today'];
                    $future = $date > $calendar['local_today'];
                @endphp
                <a class="tracker-calendar-cell {{ $count ? 'has-activity' : '' }} {{ $statusStyle($cell['state'] ?? null) }} {{ $isToday ? 'is-today' : '' }} {{ $future ? 'is-future' : '' }}"
                   href="?month={{ $month }}&date={{ $date }}#entries" @if($future) aria-disabled="true" tabindex="-1" @endif
                   aria-label="{{ $monthStart->day($day)->translatedFormat('j F') }}@if($count) · {{ $count }} {{ $t('entries', 'إدخال') }}@endif">
                    <span>{{ $day }}</span>
                    @if($count)<small>{{ $count }}</small>@endif
                </a>
            @endfor
        </div>
    </section>

    <section class="profile-panel" id="entries" aria-labelledby="entries-title">
        <div class="profile-panel-heading">
            <div><span class="profile-eyebrow">{{ $t('HISTORY', 'السجل') }}</span><h2 id="entries-title">{{ $t('Entries', 'الإدخالات') }}</h2></div>
            @if(request('date'))<a href="?month={{ $month }}#entries">{{ $t('Show all entries', 'عرض كل الإدخالات') }}</a>@endif
        </div>
        <div class="entry-list">
            @forelse($entries as $entry)
                <article class="entry-card">
                    <header>
                        <h3>{{ $entry['title'] ?: $entry['activity_date'] }}</h3>
                        <small><time>{{ $entry['activity_date'] }}</time>@if($entry['duration_minutes']) · {{ $entry['duration_minutes'] }} {{ $t('min', 'د') }}@endif @if($entry['visibility'] === 'public') · {{ $t('Public', 'عام') }}@endif</small>
                    </header>
                    @if($entry['content'])<p>{{ $entry['content'] }}</p>@endif
                    @foreach($entry['attachments'] as $asset)
                        @if($asset['type'] === 'image')<img class="entry-media" loading="lazy" src="{{ $asset['url'] }}" alt="">
                        @elseif($asset['type'] === 'video')<video class="entry-media" controls preload="metadata" src="{{ $asset['url'] }}"></video>
                        @else<a href="{{ $asset['url'] }}" rel="noreferrer nofollow" target="_blank">{{ $t('Link', 'رابط') }}</a>@endif
                    @endforeach
                    @if(in_array($entry['id'], $shareableEntries ?? [], true))
                        <a class="btn-tactile-white post-share-entry" href="{{ route('pages.posts.share', $entry['id']) }}"><span class="icon" aria-hidden="true">share</span>{{ $t('Share progress', 'مشاركة التقدم') }}</a>
                    @endif
                    @if($entry['editable'])
                        <details class="entry-manage">
                            <summary>{{ $t('Edit entry', 'تعديل الإدخال') }}</summary>
                            @include('user.trackers.entry-form', ['entry' => $entry])
                        </details>
                        <form method="post" action="{{ route('pages.entries.remove', [$tracker['id'], $entry['id']]) }}" class="entry-delete" onsubmit="return confirm('{{ $t('Delete this entry?', 'هل تريد حذف هذا الإدخال؟') }}')">
                            @csrf @method('DELETE')
                            <button class="btn-tactile-white" type="submit">{{ $t('Delete entry', 'حذف الإدخال') }}</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="people-empty">{{ $t('No entries found.', 'لا توجد إدخالات.') }}</p>
            @endforelse
        </div>
        <nav class="tracker-pager">
            @if($entries->previousPageUrl())<a class="btn-tactile-white" href="{{ $entries->previousPageUrl() }}#entries">{{ $t('Previous', 'السابق') }}</a>@endif
            @if($entries->nextPageUrl())<a class="btn-tactile-white" href="{{ $entries->nextPageUrl() }}#entries">{{ $t('Next', 'التالي') }}</a>@endif
        </nav>
    </section>

    @if($owner && ! $archived && $status === 'active')
        <dialog class="entry-composer-dialog" id="add-entry" aria-labelledby="entry-composer-title" x-data
            x-init="if (location.hash === '#add-entry' || @js($errors->any() && (bool) old('request_key'))) $el.showModal()">
            <header class="entry-composer-heading">
                <span class="heading-icon icon" aria-hidden="true">edit_note</span>
                <div><h2 id="entry-composer-title">{{ $t('Add Entry', 'إضافة تقدم') }}</h2><p>{{ $t('Track your daily streak, log milestones & build unstoppable momentum today.', 'سجّل تقدمك اليومي واحتفل بإنجازاتك وواصل بناء عاداتك.') }}</p></div>
                <button class="close-button" type="button" aria-label="{{ $t('Close', 'إغلاق') }}" onclick="this.closest('dialog').close()"><span class="icon" aria-hidden="true">close</span></button>
            </header>
            @if($errors->any() && old('request_key'))
                <ul class="entry-composer-errors" role="alert">
                    @foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach
                </ul>
            @endif
            @include('user.trackers.entry-form', ['entry' => null])
        </dialog>
    @endif

    @if($owner)
        <x-user.tracker-dialog id="edit-tracker" :title="$t('Edit Tracker', 'تعديل المتتبع')"
            :description="$t('Update your tracker details and keep moving forward.', 'حدّث تفاصيل متتبعك وواصل تقدمك.')"
            :action="route('pages.trackers.update', $tracker['id'])" method="PATCH" :submit="$t('Save changes', 'حفظ التغييرات')">
            @include('user.trackers.fields', ['tracker' => $tracker])
        </x-user.tracker-dialog>
    @endif
</div>
