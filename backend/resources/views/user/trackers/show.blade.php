@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $owner = $tracker['owner'] && auth('web')->check();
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
    $stats = $calendar['statistics'] ?? [];
    $statusStyle = fn ($state) => match ($state) { 'completed' => 'is-done', 'paused' => 'is-paused', 'missed', 'failed' => 'is-missed', default => '' };
@endphp
@if($owner)
<x-user.app :title="$tracker['title']" current="my-trackers">
<div class="trackers-page tracker-detail">
    <a class="tracker-back" href="{{ route('pages.trackers') }}"><span class="icon" aria-hidden="true">{{ $ar ? 'arrow_forward' : 'arrow_back' }}</span>{{ $t('Back to My Trackers', 'العودة إلى متتبعاتي') }}</a>

    <header class="profile-panel tracker-header">
        <div>
            <span class="profile-eyebrow">{{ $isHabit ? $t('HABIT', 'عادة') : $t('JOURNEY', 'رحلة') }}@if($category) · {{ $category }}@endif</span>
            <h1>{{ $tracker['title'] }}</h1>
            @if($tracker['description'])<p class="text-sm text-stone-600">{{ $tracker['description'] }}</p>@endif
            <div class="tracker-meta">
                <span>{{ $t(ucfirst($status), $status === 'completed' ? 'مكتمل' : ($status === 'archived' || $archived ? 'مؤرشف' : 'نشط')) }}</span>
                @if(! $isHabit && isset($tracker['day']))<span>{{ $t('Day', 'اليوم') }} {{ $tracker['day'] }}</span>@endif
                @if($tracker['target_date'] ?? null)<span>{{ $t('Target date', 'تاريخ الهدف') }}: {{ $tracker['target_date'] }}</span>@endif
                @if($tracker['timezone'] ?? $calendar['timezone'] ?? null)<span>{{ $t('Tracker timezone', 'منطقة المتتبع') }}: {{ $tracker['timezone'] ?? $calendar['timezone'] }}</span>@endif
            </div>
        </div>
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
                <a class="btn-tactile-white" href="#add-entry">{{ $t('Add entry', 'إضافة تقدم') }}</a>
            @endif
            <button class="btn-tactile-white" type="button" onclick="document.getElementById('edit-tracker').showModal()">{{ $t('Edit Tracker', 'تعديل المتتبع') }}</button>
            @foreach(['complete' => [$t('Mark complete', 'تحديد كمكتمل')], 'archive' => [$t('Archive', 'أرشفة')], 'restore' => [$t('Restore', 'استعادة')], 'reopen' => [$t('Reopen', 'إعادة فتح')]] as $action => [$label])
                @php $available = match ($action) { 'complete' => ! $archived && $status === 'active', 'archive' => ! $archived, 'restore' => $archived, 'reopen' => ! $archived && $status === 'completed', default => false }; @endphp
                @if($available)
                    <form method="post" action="{{ route('pages.trackers.transition', [$tracker['id'], $action]) }}">@csrf<button class="btn-tactile-white" type="submit">{{ $label }}</button></form>
                @endif
            @endforeach
        </div>
    </header>

    <section class="profile-panel">
        <div class="profile-panel-heading"><div><span class="profile-eyebrow">{{ $t('STATISTICS', 'الإحصاءات') }}</span><h2>{{ $isHabit ? $t('Habit summary', 'ملخص العادة') : $t('Journey summary', 'ملخص الرحلة') }}</h2></div></div>
        <div class="tracker-stats">
            @foreach([
                [$t('Entries logged', 'الإدخالات المسجّلة'), $stats['entry_count'] ?? null],
                [$t('Recorded activity days', 'أيام النشاط'), $stats['activity_days'] ?? null],
                [$t('Recorded duration', 'المدة المسجّلة') . ' (' . $t('min', 'د') . ')', $stats['duration_minutes'] ?? null],
                [$t('Latest activity', 'آخر نشاط'), $stats['latest_activity_date'] ?? null],
            ] as [$label, $value])
                <article class="profile-stat">
                    <div><strong>{{ $value ?? '—' }}</strong><small>{{ $label }}</small></div>
                </article>
            @endforeach
        </div>
    </section>

    <section class="profile-panel" aria-labelledby="calendar-title">
        <div class="profile-panel-heading">
            <div><span class="profile-eyebrow">{{ $t('ACTIVITY', 'النشاط') }}</span><h2 id="calendar-title">{{ $monthStart->translatedFormat($ar ? 'F Y' : 'F Y') }}</h2></div>
            <nav class="tracker-month-nav" aria-label="{{ $t('Months', 'الأشهر') }}">
                @if($prev)<a class="btn-tactile-white" href="?month={{ $prev }}">{{ $t('Previous', 'السابق') }}</a>@endif
                @if($next)<a class="btn-tactile-white" href="?month={{ $next }}">{{ $t('Next', 'التالي') }}</a>@endif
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

    @if(! $archived && $status === 'active')
        <section class="profile-panel" id="add-entry">
            <div class="profile-panel-heading"><div><span class="profile-eyebrow">{{ $t('TODAY', 'اليوم') }}</span><h2>{{ $t('Add entry', 'إضافة تقدم') }}</h2></div></div>
            @include('user.trackers.entry-form', ['entry' => null])
        </section>
    @endif

    <dialog id="edit-tracker" class="profile-editor-dialog" aria-labelledby="edit-tracker-title">
        <div class="editor-heading">
            <h2 id="edit-tracker-title">{{ $t('Edit Tracker', 'تعديل المتتبع') }}</h2>
            <button type="button" class="editor-close" aria-label="{{ $t('Close', 'إغلاق') }}" onclick="this.closest('dialog').close()">×</button>
        </div>
        <form method="post" action="{{ route('pages.trackers.update', $tracker['id']) }}" class="settings-stack">
            @csrf @method('PATCH')
            @include('user.trackers.fields', ['tracker' => $tracker])
            <button class="btn-tactile-green" type="submit">{{ $t('Save changes', 'حفظ التغييرات') }}</button>
        </form>
    </dialog>
</div>
</x-user.app>
@else
    @include('user.trackers.show-legacy')
@endif
