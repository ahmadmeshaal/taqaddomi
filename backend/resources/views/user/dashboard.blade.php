@php
    $ar = app()->isLocale('ar');
    $today = \Carbon\CarbonImmutable::parse($activity['local_today'])->locale(app()->getLocale());
    $hour = (int) $local_hour;
    $greeting = $hour < 12 ? ($ar ? 'صباح الخير' : 'Good morning') : ($hour < 18 ? ($ar ? 'مساء الخير' : 'Good afternoon') : ($ar ? 'مساء النور' : 'Good evening'));
    $firstName = explode(' ', trim($user['full_name']))[0];
    $dayDone = (int) $focus['completed_periods']['day'];
    $dayTotal = (int) $focus['day_requirements'];
    $progress = $dayTotal > 0 ? min(100, (int) round($dayDone / $dayTotal * 100)) : 0;
    $dayStates = ['recorded' => 'has-activity', 'empty' => '', 'unavailable' => 'is-unavailable', 'future' => 'is-unavailable'];
    $csrfRequestKey = (string) \Illuminate\Support\Str::uuid();
@endphp
<x-user.app :title="$ar ? 'لوحة التحكم' : 'Dashboard'" current="dashboard">
    <section class="dashboard-welcome">
        <div>
            <span class="dashboard-date">{{ $today->translatedFormat($ar ? 'l، j F Y' : 'l, F j, Y') }}</span>
            <h1><span>{{ $greeting }}</span>, <span id="greeting-name">{{ $firstName }}</span> <span class="wave" aria-hidden="true">✦</span></h1>
            <p>{{ $ar ? 'يوم جديد فرصة جديدة لتكون حاضرًا لنفسك.' : 'A fresh day is a fresh chance to show up for yourself.' }}</p>
        </div>
        <a class="btn-tactile-green welcome-add-button" href="{{ route('pages.add-entry') }}"><span class="icon" aria-hidden="true">add</span>{{ $ar ? 'سجّل تقدم اليوم' : 'Log today’s progress' }}</a>
    </section>

    <section class="week-panel" aria-labelledby="week-title">
        <div class="week-heading">
            <div>
                <span class="dashboard-eyebrow">{{ $ar ? 'أسبوعك، يوماً بيوم' : 'YOUR WEEK, ONE DAY AT A TIME' }}</span>
                <h2 id="week-title">{{ $ar ? 'إيقاع الأسبوع' : 'Weekly rhythm' }}</h2>
            </div>
            @php $loggedDays = collect($activity['week'])->where('state', 'recorded')->count(); @endphp
            <span class="week-summary">{{ $ar ? ($loggedDays === 0 ? 'لا نشاط هذا الأسبوع' : $loggedDays.' أيام نشطة هذا الأسبوع') : ($loggedDays.' '.\Illuminate\Support\Str::plural('day', $loggedDays).' logged this week') }}</span>
        </div>
        <div class="week-strip">
            @foreach($activity['week'] as $day)
                @php $date = \Carbon\CarbonImmutable::parse($day['date']); $isToday = $day['date'] === $activity['local_today']; @endphp
                <a class="week-day {{ $dayStates[$day['state']] ?? '' }}{{ $isToday ? ' is-today' : '' }}" href="{{ route('pages.dashboard', ['month' => $date->format('Y-m'), 'date' => $day['date']]) }}#dashboard-recent"
                   aria-label="{{ $date->translatedFormat('l j F') }}{{ $day['state'] === 'recorded' ? ($ar ? '، نشاط مسجل' : ', Activity recorded') : '' }}"
                   @if($isToday) aria-current="date" @endif>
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
                    <span class="dashboard-eyebrow">{{ $ar ? 'اجعل اليوم يستحق' : 'MAKE TODAY COUNT' }}</span>
                    <h2 id="today-title">{{ $ar ? 'تركيزك لليوم' : 'Your focus for today' }}</h2>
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
                    @endphp
                    <article class="today-tracker-row">
                        <span class="today-tracker-icon"><span class="icon" aria-hidden="true">{{ $icon }}</span></span>
                        <div class="today-tracker-copy">
                            <strong><a href="{{ route('pages.tracker', $tracker['id']) }}">{{ $tracker['title'] }}</a></strong>
                            <small>{{ $category ?: ($isHabit ? ($ar ? 'عادة' : 'Habit') : ($ar ? 'رحلة' : 'Journey')) }}@if($tracker['day'] !== null) · {{ $ar ? 'اليوم '.$tracker['day'] : 'Day '.$tracker['day'] }}@endif @if($tracker['entry_count'] !== null) · {{ $tracker['entry_count'] }} {{ $ar ? 'إدخال' : ($tracker['entry_count'] === 1 ? 'entry' : 'entries') }}@endif</small>
                            @if($tracker['activity_restricted'])<small>{{ $ar ? 'النشاط مقيّد' : 'Activity restricted' }}</small>@endif
                        </div>
                        @if($isHabit && ($tracker['can_check_in'] ?? false))
                            <form method="post" action="{{ route('pages.check-in', $tracker['id']) }}">
                                @csrf
                                <input type="hidden" name="request_key" value="{{ $csrfRequestKey }}">
                                <input type="hidden" name="activity_date" value="{{ $activity['local_today'] }}">
                                <button class="today-tracker-action" type="submit">{{ $ar ? 'تم اليوم' : 'Check in' }}</button>
                            </form>
                        @elseif(! $isHabit && $tracker['can_record_entry'])
                            <a class="today-tracker-action" href="{{ route('pages.tracker', $tracker['id']) }}"><span class="icon" aria-hidden="true">add</span>{{ $ar ? 'إضافة تقدم' : 'Add entry' }}</a>
                        @endif
                    </article>
                @empty
                    <p>{{ $ar ? 'لا توجد متتبعات نشطة بعد.' : 'No active trackers yet.' }} <a href="{{ route('pages.trackers') }}">{{ $ar ? 'أنشئ متتبعك الأول' : 'Create your first tracker' }}</a></p>
                @endforelse
            </div>
        </section>

        <aside class="dashboard-aside">
            <section class="daily-note">
                <span class="daily-note-icon icon" aria-hidden="true">wb_sunny</span>
                <span class="dashboard-eyebrow">{{ $ar ? 'فكرة اليوم' : 'A THOUGHT FOR TODAY' }}</span>
                <blockquote>{{ $ar ? '«خطوات صغيرة كل يوم تصنع تغييرًا كبيرًا.»' : '“Small steps every day add up to big change.”' }}</blockquote>
                <p>{{ $ar ? 'لا تحتاج إلى يوم مثالي. خطوة صغيرة تكفي.' : 'You don’t need a perfect day. Just one small step.' }}</p>
            </section>
            <section class="community-nudge">
                <span class="community-nudge-icon icon" aria-hidden="true">diversity_3</span>
                <span><strong>{{ $ar ? 'نشاط المجتمع' : 'Community activity' }}</strong><small>{{ $ar ? 'سيتوفر في تحديث لاحق.' : 'Coming in a later update.' }}</small></span>
            </section>
        </aside>
    </div>

    <section class="details-panel entries-panel" id="dashboard-recent" aria-labelledby="dashboard-recent-title">
        <div class="panel-heading">
            <h2 id="dashboard-recent-title">{{ $ar ? 'النشاط الأخير' : 'Recent activity' }}</h2>
        </div>
        @forelse($activity['recent'] as $recent)
            <article class="today-tracker-row">
                <div class="today-tracker-copy">
                    <strong>{{ $recent['title'] ?? $recent['tracker_title'] }}</strong>
                    <small><a href="{{ route('pages.tracker', $recent['tracker_id']) }}">{{ $recent['tracker_title'] }}</a> · {{ $recent['activity_date'] }}</small>
                    <p>{{ $recent['summary'] }}</p>
                </div>
            </article>
        @empty
            <p>{{ $ar ? 'لا يوجد نشاط مسجّل بعد.' : 'No activity recorded yet.' }}</p>
        @endforelse
    </section>

    <details class="details-panel">
        <summary>{{ $ar ? 'التحليلات الشخصية' : 'Personal analytics' }}</summary>
        @include('user.analytics')
    </details>
</x-user.app>
