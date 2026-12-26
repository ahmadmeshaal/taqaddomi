@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $metrics = [
        'entry_count' => $t('Recorded entries', 'السجلات المسجلة'),
        'activity_days' => $t('Activity days', 'أيام النشاط'),
        'duration_minutes' => $t('Recorded minutes', 'الدقائق المسجلة'),
        'eligible_attempts' => $t('Eligible Habit attempts', 'محاولات العادات المؤهلة'),
    ];
    $units = ['day' => $t('Days', 'أيام'), 'week' => $t('Weeks', 'أسابيع'), 'month' => $t('Months', 'أشهر')];
    $changeText = function (array $change) use ($t) {
        return match ($change['state'] ?? 'no_activity') {
            'no_activity' => $t('No activity in either period', 'لا نشاط في الفترتين'),
            'new_activity' => $t('New activity; previous period was zero', 'نشاط جديد؛ كانت الفترة السابقة صفراً'),
            default => (($change['percentage'] ?? 0) > 0 ? '+' : '') . ($change['percentage'] ?? 0) . '% ' . $t('vs previous period', 'مقارنة بالفترة السابقة'),
        };
    };
    $timelineJson = json_encode($analytics['timeline'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
@endphp
<section id="personal-analytics" class="personal-analytics journey-ui" aria-labelledby="personal-analytics-title">
    <div class="details-panel">
        <div class="panel-heading"><h2 id="personal-analytics-title">{{ $t('Personal analytics', 'تحليلاتك الشخصية') }}</h2></div>
        <p class="analytics-intro">{{ $t('Review your recorded activity against the preceding equal-length period. Available on every plan.', 'راجع ما سجلته، وقارنه بالفترة السابقة المساوية لها. متاحة لجميع الخطط.') }}</p>

        <form method="get" action="{{ route('pages.dashboard') }}#personal-analytics" class="analytics-controls"
              x-data="{ custom: {{ request('range') === 'custom' ? 'true' : 'false' }} }">
            @if(request('tracker_id'))<input type="hidden" name="tracker_id" value="{{ request('tracker_id') }}">@endif
            <label>{{ $t('Date range', 'الفترة') }}
                <select name="range" @change="custom = $event.target.value === 'custom'">
                    @foreach(['7', '30', '90', 'custom'] as $value)
                        <option value="{{ $value }}" @selected((string) request('range', '30') === $value)>{{ $value === 'custom' ? $t('Custom range', 'فترة مخصصة') : ($ar ? 'آخر '.$value.' يوماً' : 'Last '.$value.' days') }}</option>
                    @endforeach
                </select>
            </label>
            <label x-show="custom">{{ $t('From', 'من') }}
                <input type="date" name="from" value="{{ request('from', $analytics['period']['from']) }}" min="1900-01-01" max="{{ $analytics['local_today'] }}" :disabled="!custom" :required="custom">
            </label>
            <label x-show="custom">{{ $t('To', 'إلى') }}
                <input type="date" name="to" value="{{ request('to', $analytics['period']['to']) }}" min="1900-01-01" max="{{ $analytics['local_today'] }}" :disabled="!custom" :required="custom">
            </label>
            <label>{{ $t('Tracker type', 'نوع المتتبع') }}
                <select name="type">
                    <option value="">{{ $t('All trackers', 'الكل') }}</option>
                    <option value="journey" @selected(request('type') === 'journey')>{{ $t('Journeys', 'رحلات') }}</option>
                    <option value="habit" @selected(request('type') === 'habit')>{{ $t('Habits', 'عادات') }}</option>
                </select>
            </label>
            <label>{{ $t('Chart interval', 'تجميع الرسم') }}
                <select name="interval">
                    @foreach($units as $unit => $label)
                        <option value="{{ $unit }}" @selected($analytics['interval'] === $unit)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="btn-tactile-green" type="submit">{{ $t('Apply range', 'تطبيق الفترة') }}</button>
            @if(request('tracker_id'))
                <a class="btn-tactile-white" href="{{ route('pages.dashboard', request()->except(['tracker_id', 'tracker_page'])) }}#personal-analytics">{{ $t('Clear tracker filter', 'إلغاء تصفية المتتبع') }}</a>
            @endif
        </form>

        <p class="analytics-period" role="status">
            <time>{{ $analytics['period']['from'] }}</time> – <time>{{ $analytics['period']['to'] }}</time> · <bdi>{{ $analytics['timezone'] }}</bdi><br>
            {{ $t('Compared with:', 'المقارنة:') }} <time>{{ $analytics['previous_period']['from'] }}</time> – <time>{{ $analytics['previous_period']['to'] }}</time>
        </p>

        @if($analytics['statistics']['entry_count'] === 0)
            <p class="analytics-empty">{{ $t('No entries in this period. Change the range or record progress when you are ready.', 'لا سجلات في هذه الفترة. غيّر الفترة أو سجّل تقدمك عندما تكون مستعداً.') }}</p>
        @endif

        <dl class="analytics-metrics">
            @foreach($metrics as $key => $label)
                <div data-metric="{{ $key }}">
                    <dt>{{ $label }}</dt>
                    <dd>{{ $analytics['statistics'][$key] }}</dd>
                    <small>{{ $changeText($analytics['changes'][$key] ?? []) }}</small>
                    <small>{{ $t('Previous:', 'السابق:') }} {{ $analytics['previous_statistics'][$key] }}</small>
                </div>
            @endforeach
        </dl>

        <p class="analytics-note">{{ $t('Entries, days and minutes use the logging date in your account timezone. Backdated entries count as recorded activity without repairing Habit streaks.', 'تُحتسب السجلات والأيام والمدة حسب وقت التسجيل في منطقة حسابك الزمنية؛ تشمل السجلات المدخلة بأثر رجعي دون إصلاح سلاسل العادات.') }}</p>

        <div x-data="{ metric: 'entry_count', rows: {{ $timelineJson }}, maxVal() { return Math.max(1, ...this.rows.map(r => Number(r[this.metric] || 0))); } }">
            <div class="panel-heading analytics-chart-heading">
                <h3>{{ $t('Activity over time', 'النشاط عبر الوقت') }}</h3>
                <label>{{ $t('Chart metric', 'المقياس') }}
                    <select x-model="metric" aria-label="{{ $t('Chart metric', 'المقياس') }}">
                        @foreach($metrics as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                </label>
            </div>
            <div class="analytics-chart" role="img" aria-label="{{ $t('Activity over time values', 'قيم النشاط عبر الوقت') }}">
                <div class="analytics-bars">
                    <template x-for="row in rows" :key="row.from">
                        <div class="analytics-bar-col" :title="row.from + ': ' + row[metric]">
                            <div class="analytics-bar" :style="'height:' + Math.max(2, Math.round((row[metric] / maxVal()) * 140)) + 'px'"></div>
                            <span class="analytics-bar-label" x-text="row.from.slice(5)"></span>
                        </div>
                    </template>
                </div>
            </div>
            <details class="analytics-data">
                <summary>{{ $t('View chart data', 'عرض بيانات الرسم') }}</summary>
                <div class="analytics-table-wrap">
                    <table>
                        <caption>{{ $t('Activity over time values', 'قيم النشاط عبر الوقت') }}</caption>
                        <thead><tr><th scope="col">{{ $t('Period', 'الفترة') }}</th>@foreach($metrics as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach($analytics['timeline'] as $row)
                                <tr><th scope="row">{{ $row['from'] }} – {{ $row['to'] }}</th>@foreach(array_keys($metrics) as $key)<td>{{ $row[$key] }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </div>

        <section class="analytics-section">
            <h3>{{ $t('Habit scoring periods', 'فترات العادات') }}</h3>
            <p class="analytics-note">{{ $t('Assigned to the last effective day of each period in the fixed tracker timezone. Skipped, unscheduled and unresolved periods are excluded. Units are never combined.', 'حسب التاريخ الفعلي وآخر يوم في الفترة بمنطقة المتتبع الثابتة. تُستبعد الفترات المتخطاة وغير المجدولة وغير المحسومة؛ لا تُجمع الوحدات المختلفة.') }}</p>
            <div class="analytics-table-wrap">
                <table>
                    <thead><tr><th scope="col">{{ $t('Unit', 'الوحدة') }}</th><th scope="col">{{ $t('Completed / previous', 'مكتملة / سابقة') }}</th><th scope="col">{{ $t('Failed / previous', 'غير مكتملة / سابقة') }}</th></tr></thead>
                    <tbody>
                        @foreach($analytics['habit_periods'] as $unit => $row)
                            <tr>
                                <th scope="row">{{ $units[$unit] ?? $unit }}</th>
                                <td><bdi dir="ltr">{{ $row['completed'] }} / {{ $row['previous_completed'] }}</bdi></td>
                                <td><bdi dir="ltr">{{ $row['failed'] }} / {{ $row['previous_failed'] }}</bdi></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="analytics-section">
            <h3>{{ $t('Activity by tracker', 'النشاط حسب المتتبع') }}</h3>
            @if($analytics['trackers']['total'] === 0)
                <p>{{ $t('No available trackers.', 'لا متتبعات متاحة.') }}</p>
            @else
                <ul class="analytics-breakdown">
                    @foreach($analytics['trackers']['data'] as $row)
                        <li>
                            <div><a href="{{ route('pages.tracker', $row['id']) }}">{{ $row['title'] }}</a><small>{{ $row['type'] === 'habit' ? $t('Habit', 'عادة') : $t('Journey', 'رحلة') }}</small></div>
                            <span>{{ $row['statistics']['entry_count'] }} {{ $t('entries', 'سجل') }} · {{ $row['statistics']['activity_days'] }} {{ $t('days', 'يوم') }} · {{ $row['statistics']['duration_minutes'] }} {{ $t('min', 'دقيقة') }}</span>
                            @unless(request('tracker_id'))
                                <a class="btn-tactile-white" href="{{ request()->fullUrlWithQuery(['tracker_id' => $row['id'], 'tracker_page' => 1]) }}#personal-analytics">{{ $t('Filter', 'تصفية') }}</a>
                            @endunless
                        </li>
                    @endforeach
                </ul>
                <nav class="analytics-pagination" aria-label="{{ $t('Analytics tracker pages', 'صفحات تحليلات المتتبعات') }}">
                    @if($analytics['trackers']['page'] > 1)
                        <a class="btn-tactile-white" href="{{ request()->fullUrlWithQuery(['tracker_page' => $analytics['trackers']['page'] - 1]) }}#personal-analytics">{{ $t('Previous', 'السابق') }}</a>
                    @endif
                    <span>{{ $analytics['trackers']['page'] }} / {{ $analytics['trackers']['last_page'] }} · {{ $analytics['trackers']['total'] }} {{ $t('trackers', 'متتبع') }}</span>
                    @if($analytics['trackers']['page'] < $analytics['trackers']['last_page'])
                        <a class="btn-tactile-white" href="{{ request()->fullUrlWithQuery(['tracker_page' => $analytics['trackers']['page'] + 1]) }}#personal-analytics">{{ $t('Next', 'التالي') }}</a>
                    @endif
                </nav>
            @endif
        </section>

        <section class="analytics-section">
            <h3>{{ $t('Activity by category', 'النشاط حسب التصنيف') }}</h3>
            <ul class="analytics-breakdown">
                @foreach($analytics['categories'] as $row)
                    <li>
                        <strong>{{ $row['category'] ? ($ar ? $row['category']['name_ar'] : $row['category']['name_en']) : $t('Uncategorized', 'دون تصنيف') }}</strong>
                        <span>{{ $row['statistics']['entry_count'] }} {{ $t('entries', 'سجل') }} · {{ $row['statistics']['activity_days'] }} {{ $t('days', 'يوم') }} · {{ $row['statistics']['duration_minutes'] }} {{ $t('min', 'دقيقة') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</section>
