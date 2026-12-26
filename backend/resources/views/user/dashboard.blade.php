@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $today = \Carbon\CarbonImmutable::parse($activity['local_today'])->locale(app()->getLocale());
    $hour = (int) $local_hour;
    $greeting = $hour < 12 ? $t('Good morning', 'صباح الخير') : ($hour < 18 ? $t('Good afternoon', 'مساء الخير') : $t('Good evening', 'مساء النور'));
    $firstName = explode(' ', trim($user['full_name']))[0];
    $dayDone = (int) $focus['completed_periods']['day'];
    $dayTotal = (int) $focus['day_requirements'];
    $progress = $dayTotal > 0 ? min(100, (int) round($dayDone / $dayTotal * 100)) : 0;
    $dayStates = ['recorded' => 'has-activity', 'empty' => '', 'unavailable' => 'is-unavailable', 'future' => 'is-unavailable'];
    $csrfRequestKey = (string) \Illuminate\Support\Str::uuid();
    $calendar = $activity['calendar'];
    $month = $calendar['month'];
    $monthStart = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month);
    $prevMonth = $month > $calendar['minimum_month'] ? $monthStart->subMonth()->format('Y-m') : null;
    $nextMonth = $month < $calendar['maximum_month'] ? $monthStart->addMonth()->format('Y-m') : null;
    $dayMap = collect($calendar['days'] ?? [])->keyBy('date');
    $weekdays = $ar ? ['أحد', 'اثنين', 'ثلاثاء', 'أربعاء', 'خميس', 'جمعة', 'سبت'] : ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    $selectedDate = $activity['selected_date'] ?? null;
    $periodStatus = fn ($s) => match ($s) {
        'completed' => $t('Completed', 'مكتمل'),
        'partial' => $t('Partial', 'جزئي'),
        'missed' => $t('Missed', 'فائت'),
        'in_progress' => $t('In progress', 'قيد التقدم'),
        default => $t('Upcoming', 'قادم'),
    };
@endphp
<x-user.app :title="$t('Dashboard', 'لوحة التحكم')" current="dashboard">
<div class="personal-dashboard">
    <section class="dashboard-welcome">
        <div>
            <span class="dashboard-date">{{ $today->translatedFormat($ar ? 'l، j F Y' : 'l, F j, Y') }}</span>
            <h1><span>{{ $greeting }}</span>, <span id="greeting-name">{{ $firstName }}</span> <span class="wave" aria-hidden="true">✦</span></h1>
            <p>{{ $t('A fresh day is a fresh chance to show up for yourself.', 'يوم جديد فرصة جديدة لتكون حاضرًا لنفسك.') }}</p>
        </div>
        <a class="btn-tactile-green welcome-add-button" href="{{ route('pages.add-entry') }}"><span class="icon" aria-hidden="true">add</span>{{ $t('Log today’s progress', 'سجّل تقدم اليوم') }}</a>
    </section>

    <section class="week-panel" aria-labelledby="week-title">
        <div class="week-heading">
            <div>
                <span class="dashboard-eyebrow">{{ $t('YOUR WEEK, ONE DAY AT A TIME', 'أسبوعك، يوماً بيوم') }}</span>
                <h2 id="week-title">{{ $t('Weekly rhythm', 'إيقاع الأسبوع') }}</h2>
            </div>
            @php $loggedDays = collect($activity['week'])->where('state', 'recorded')->count(); @endphp
            <span class="week-summary">{{ $ar ? ($loggedDays === 0 ? 'لا نشاط هذا الأسبوع' : $loggedDays.' أيام نشطة هذا الأسبوع') : ($loggedDays.' '.\Illuminate\Support\Str::plural('day', $loggedDays).' logged this week') }}</span>
        </div>
        <div class="week-strip">
            @foreach($activity['week'] as $day)
                @php $date = \Carbon\CarbonImmutable::parse($day['date']); $isToday = $day['date'] === $activity['local_today']; @endphp
                <a class="week-day {{ $dayStates[$day['state']] ?? '' }}{{ $isToday ? ' is-today' : '' }}" href="{{ route('pages.dashboard', ['month' => $date->format('Y-m'), 'date' => $day['date']]) }}#dashboard-recent"
                   aria-label="{{ $date->translatedFormat('l j F') }}{{ $day['state'] === 'recorded' ? $t(', Activity recorded', '، نشاط مسجل') : '' }}"
                   @if($isToday) aria-current="date" @endif
                   @if($selectedDate === $day['date']) aria-pressed="true" @endif>
                    <span class="week-day-name">{{ $date->translatedFormat('D') }}</span>
                    <span class="week-day-number">{{ $date->format('j') }}</span>
                    <span class="week-day-check" aria-hidden="true">{{ $day['state'] === 'recorded' ? '✓' : '' }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <div class="dashboard-workspace">
        <section class="today-panel" aria-labelledby="today-title">
            <div class="today-panel-heading">
                <div>
                    <span class="dashboard-eyebrow">{{ $t('MAKE TODAY COUNT', 'اجعل اليوم يستحق') }}</span>
                    <h2 id="today-title">{{ $t('Your focus for today', 'تركيزك لليوم') }}</h2>
                </div>
                <span class="today-progress-badge">{{ $dayDone }} / {{ $dayTotal }}</span>
            </div>
            <div class="today-progress-track" aria-hidden="true"><span style="width: {{ $progress }}%"></span></div>

            <div class="today-tracker-list">
                @forelse($focus['trackers'] as $tracker)
                    @php
                        $isHabit = $tracker['type'] === 'habit';
                        $category = $tracker['category'] ? ($ar ? $tracker['category']['name_ar'] : $tracker['category']['name_en']) : null;
                        $icon = $isHabit ? 'spa' : (($tracker['category']['name_en'] ?? null) === 'Reading' ? 'menu_book' : 'track_changes');
                        $hp = $tracker['habit_progress'] ?? null;
                    @endphp
                    <article class="today-tracker-row">
                        <span class="today-tracker-icon"><span class="icon" aria-hidden="true">{{ $icon }}</span></span>
                        <div class="today-tracker-copy">
                            <strong><a href="{{ route('pages.tracker', $tracker['id']) }}">{{ $tracker['title'] }}</a></strong>
                            <small>{{ $category ?: ($isHabit ? $t('Habit', 'عادة') : $t('Journey', 'رحلة')) }}@if($tracker['day'] !== null) · {{ $t('Day '.$tracker['day'], 'اليوم '.$tracker['day']) }}@endif @if($tracker['entry_count'] !== null) · {{ $tracker['entry_count'] }} {{ $ar ? 'إدخال' : ($tracker['entry_count'] === 1 ? 'entry' : 'entries') }}@endif</small>
                            @if($tracker['activity_restricted'])
                                <small>{{ $t('Activity restricted', 'النشاط مقيّد') }}</small>
                            @elseif($hp)
                                <small class="habit-card-progress">
                                    @if(($hp['state'] ?? null) === 'paused'){{ $t('Scoring paused', 'الحساب متوقف مؤقتًا') }}
                                    @elseif(!empty($hp['period'])){{ $periodStatus($hp['period']['status'] ?? '') }}@if($hp['period']['required_attempts'] !== null) · <bdi>{{ $hp['period']['eligible_attempts'] }} / {{ $hp['period']['required_attempts'] }}</bdi>@endif
                                    @else{{ $t('No effective schedule', 'لا يوجد جدول فعّال') }}@endif
                                    @if(!empty($hp['streak'])) · {{ $t('Current streak', 'السلسلة الحالية') }} <bdi>{{ $hp['streak']['current'] }}</bdi>@endif
                                </small>
                            @endif
                        </div>
                        @if($isHabit && ($tracker['can_check_in'] ?? false))
                            <form method="post" action="{{ route('pages.check-in', $tracker['id']) }}">
                                @csrf
                                <input type="hidden" name="request_key" value="{{ $csrfRequestKey }}">
                                <input type="hidden" name="activity_date" value="{{ $activity['local_today'] }}">
                                <button class="today-tracker-action" type="submit">{{ $t('Check in', 'تم اليوم') }}</button>
                            </form>
                        @elseif(! $isHabit && $tracker['can_record_entry'])
                            <a class="today-tracker-action" href="{{ route('pages.tracker', $tracker['id']) }}#add-entry"><span class="icon" aria-hidden="true">add</span>{{ $t('Add entry', 'إضافة تقدم') }}</a>
                        @endif
                    </article>
                @empty
                    <p>{{ $t('No active trackers yet.', 'لا توجد متتبعات نشطة بعد.') }} <a href="{{ route('pages.trackers') }}">{{ $t('Create your first tracker', 'أنشئ متتبعك الأول') }}</a></p>
                @endforelse
            </div>
            <div class="dashboard-quick-actions">
                <a href="{{ route('pages.trackers') }}">{{ $t('View My Trackers', 'متتبعاتي') }}</a>
            </div>
        </section>

        <aside class="dashboard-aside">
            <section class="daily-note">
                <span class="daily-note-icon icon" aria-hidden="true">wb_sunny</span>
                <span class="dashboard-eyebrow">{{ $t('A THOUGHT FOR TODAY', 'فكرة اليوم') }}</span>
                <blockquote>{{ $t('“Small steps every day add up to big change.”', '«خطوات صغيرة كل يوم تصنع تغييرًا كبيرًا.»') }}</blockquote>
                <p>{{ $t('You don’t need a perfect day. Just one small step.', 'لا تحتاج إلى يوم مثالي. خطوة صغيرة تكفي.') }}</p>
            </section>
            <section class="community-nudge">
                <span class="community-nudge-icon icon" aria-hidden="true">diversity_3</span>
                <span><strong>{{ $t('Community activity', 'نشاط المجتمع') }}</strong><small>{{ $t('Coming in a later update.', 'سيتوفر في تحديث لاحق.') }}</small></span>
            </section>
        </aside>
    </div>

    <div class="dashboard-workspace journey-ui dashboard-activity">
        <div class="dashboard-activity-column">
            <section class="details-panel calendar-panel" aria-labelledby="dashboard-calendar-title">
                <div class="panel-heading calendar-heading">
                    <div>
                        <span class="panel-eyebrow">{{ $t('PERSONAL ACTIVITY', 'نشاطك الشخصي') }}</span>
                        <h2 id="dashboard-calendar-title">{{ $t('Activity Calendar', 'تقويم النشاط') }} · {{ $monthStart->translatedFormat('F Y') }}</h2>
                    </div>
                    <nav class="tracker-month-nav" aria-label="{{ $t('Months', 'الأشهر') }}">
                        @if($prevMonth)<a class="btn-tactile-white" href="{{ route('pages.dashboard', ['month' => $prevMonth]) }}#dashboard-calendar-title">{{ $t('Previous', 'السابق') }}</a>@endif
                        @if($nextMonth)<a class="btn-tactile-white" href="{{ route('pages.dashboard', ['month' => $nextMonth]) }}#dashboard-calendar-title">{{ $t('Next', 'التالي') }}</a>@endif
                    </nav>
                </div>
                <div class="tracker-calendar" role="grid" aria-label="{{ $monthStart->translatedFormat('F Y') }}">
                    @foreach($weekdays as $name)<span class="tracker-calendar-head" role="columnheader">{{ $name }}</span>@endforeach
                    @for($blank = 0; $blank < $calendar['first_weekday']; $blank++)<span class="tracker-calendar-cell is-blank" aria-hidden="true"></span>@endfor
                    @for($day = 1; $day <= $monthStart->daysInMonth; $day++)
                        @php
                            $date = $monthStart->day($day)->format('Y-m-d');
                            $cell = $dayMap->get($date);
                            $count = (int) ($cell['entry_count'] ?? 0);
                            $isToday = $date === $activity['local_today'];
                            $future = ($cell['state'] ?? '') === 'future' || $date > $activity['local_today'];
                            $unavail = ($cell['state'] ?? '') === 'unavailable';
                        @endphp
                        <a class="tracker-calendar-cell {{ $count ? 'has-activity' : '' }} {{ $isToday ? 'is-today' : '' }} {{ ($future || $unavail) ? 'is-future' : '' }} {{ $selectedDate === $date ? 'is-active' : '' }}"
                           href="{{ route('pages.dashboard', ['month' => $month, 'date' => $date]) }}#dashboard-recent"
                           @if($future || $unavail) aria-disabled="true" tabindex="-1" @endif
                           aria-label="{{ $monthStart->day($day)->translatedFormat('j F') }}@if($count) · {{ $count }} {{ $t('entries', 'إدخال') }}@endif">
                            <span>{{ $day }}</span>
                            @if($count)<small>{{ $count }}</small>@endif
                        </a>
                    @endfor
                </div>
                <div class="calendar-selection">
                    <p>{{ $t('Activity is shown by when it was logged', 'تُعرض السجلات حسب وقت تسجيلها') }} · <bdi>{{ $activity['timezone'] }}</bdi></p>
                    @if($selectedDate)<a href="{{ route('pages.dashboard', ['month' => $month]) }}#dashboard-recent">{{ $t('Show recent', 'النشاط الأخير') }}</a>@endif
                </div>
            </section>

            <section class="details-panel entries-panel" id="dashboard-recent" aria-labelledby="dashboard-recent-title">
                <div class="panel-heading">
                    <h2 id="dashboard-recent-title">{{ $selectedDate ? $selectedDate : $t('Recent activity', 'النشاط الأخير') }}</h2>
                    @if($selectedDate)<a class="btn-tactile-white" href="{{ route('pages.dashboard') }}#dashboard-recent">{{ $t('Show recent', 'النشاط الأخير') }}</a>@endif
                </div>
                @forelse($activity['recent'] as $recent)
                    <article class="today-tracker-row">
                        <div class="today-tracker-copy">
                            <strong><a href="{{ route('pages.tracker', $recent['tracker_id']) }}#entries">{{ $recent['tracker_title'] }}</a></strong>
                            <p>{{ $recent['title'] ?: ($recent['summary'] ?: ($recent['check_in'] ? $t('Private Habit check-in', 'محاولة عادة خاصة') : $t('Progress entry', 'سجل تقدم'))) }}</p>
                            <small>{{ $t('Logged', 'تاريخ التسجيل') }} <bdi>{{ $recent['logged_date'] }}</bdi>@if($recent['backdated'] || $recent['logged_date'] !== $recent['activity_date']) · {{ $recent['backdated'] ? $t('Backdated to', 'مسجل بأثر رجعي بتاريخ') : $t('Tracker date', 'تاريخ المتتبع') }} <bdi>{{ $recent['activity_date'] }}</bdi>@endif</small>
                        </div>
                    </article>
                @empty
                    <p class="empty-entry-history">{{ $selectedDate ? $t('No activity logged on this day.', 'لا سجلات في هذا اليوم.') : $t('No progress logged yet.', 'لم تسجّل أي تقدم بعد.') }}</p>
                @endforelse
            </section>
        </div>

        <section class="details-panel dashboard-metrics" aria-labelledby="dashboard-statistics">
            <div class="panel-heading">
                <h2 id="dashboard-statistics">{{ $t('Progress overview', 'ملخص التقدم') }}</h2>
                <span class="icon" aria-hidden="true">monitoring</span>
            </div>
            <dl class="information-grid">
                <div><dt>{{ $t('Trackers', 'المتتبعات') }}</dt><dd>{{ $tracker_counts['total'] }}</dd></div>
                <div><dt>{{ $t('Active', 'نشطة') }}</dt><dd>{{ $tracker_counts['active'] }}</dd></div>
                <div><dt>{{ $t('Completed', 'مكتملة') }}</dt><dd>{{ $tracker_counts['completed'] }}</dd></div>
                <div><dt>{{ $t('Archived', 'مؤرشفة') }}</dt><dd>{{ $tracker_counts['archived'] }}</dd></div>
            </dl>
            <div class="calendar-selection">
                <h3>{{ $t('Completed periods in focus', 'الفترات المكتملة للمتتبعات المعروضة') }}</h3>
                <p>{{ $t('Days', 'أيام') }} <bdi>{{ $focus['completed_periods']['day'] }}</bdi> · {{ $t('Weeks', 'أسابيع') }} <bdi>{{ $focus['completed_periods']['week'] }}</bdi> · {{ $t('Months', 'أشهر') }} <bdi>{{ $focus['completed_periods']['month'] }}</bdi></p>
            </div>
            <div class="calendar-selection">
                <h3>{{ $t('Displayed month activity', 'نشاط الشهر المعروض') }}</h3>
                <dl class="information-grid">
                    <div><dt>{{ $t('Recorded entries', 'سجلات التقدم') }}</dt><dd>{{ $activity['statistics']['entry_count'] }}</dd></div>
                    <div><dt>{{ $t('Activity days', 'أيام النشاط') }}</dt><dd>{{ $activity['statistics']['activity_days'] }}</dd></div>
                    <div><dt>{{ $t('Eligible Habit attempts', 'المحاولات المؤهلة') }}</dt><dd>{{ $activity['statistics']['eligible_attempts'] }}</dd></div>
                    <div><dt>{{ $t('Recorded duration', 'المدة المسجلة') }}</dt><dd>{{ $activity['statistics']['duration_minutes'] }} {{ $t('min', 'دقيقة') }}</dd></div>
                </dl>
            </div>
        </section>
    </div>

    @include('user.analytics')
</div>
</x-user.app>
