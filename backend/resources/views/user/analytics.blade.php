<section id="analytics">
    <h2>{{ __('Personal analytics') }}</h2>
    <form method="get" action="{{ route('pages.dashboard') }}#analytics" x-data="{ custom: {{ request('range') === 'custom' ? 'true' : 'false' }} }">
        <label>{{ __('Range') }} <select name="range" @change="custom = $event.target.value === 'custom'">
            @foreach(['7','30','90','custom'] as $value)<option value="{{ $value }}" @selected((string) request('range', '7') === $value)>{{ $value === 'custom' ? __('Custom') : $value.' '.__('days') }}</option>@endforeach
        </select></label>
        <fieldset x-show="custom" :disabled="!custom"><x-user.field type="date" name="from" label="From" :value="$analytics['period']['from']" /><x-user.field type="date" name="to" label="To" :value="$analytics['period']['to']" /></fieldset>
        <label>{{ __('Interval') }} <select name="interval">
            @foreach(['day','week','month'] as $interval)<option value="{{ $interval }}" @selected($analytics['interval'] === $interval)>{{ __(ucfirst($interval)) }}</option>@endforeach
        </select></label>
        <button>{{ __('Apply') }}</button>
    </form>
    <p><time>{{ $analytics['period']['from'] }}</time> – <time>{{ $analytics['period']['to'] }}</time> · {{ $analytics['timezone'] }}</p>
    <table><thead><tr><th>{{ __('Measure') }}</th><th>{{ __('Current period') }}</th><th>{{ __('Previous period') }}</th></tr></thead><tbody>
        @foreach(['entry_count' => 'Entries', 'activity_days' => 'Active days', 'duration_minutes' => 'Minutes', 'eligible_attempts' => 'Eligible attempts'] as $key => $label)
            <tr><th>{{ __($label) }}</th><td>{{ $analytics['statistics'][$key] }}</td><td>{{ $analytics['previous_statistics'][$key] }}</td></tr>
        @endforeach
    </tbody></table>
    <details open><summary>{{ __('Activity history') }}</summary>
        @foreach($analytics['timeline'] as $period)
            <p><time>{{ $period['from'] }}</time> <meter min="0" max="{{ max(1, $analytics['statistics']['entry_count']) }}" value="{{ $period['entry_count'] }}"></meter> {{ $period['entry_count'] }}</p>
        @endforeach
    </details>
    <details><summary>{{ __('Trackers') }}</summary>
        @foreach($analytics['trackers']['data'] as $row)<p><a href="{{ route('pages.tracker', $row['id']) }}">{{ $row['title'] }}</a> · {{ $row['statistics']['entry_count'] }}</p>@endforeach
        @if($analytics['trackers']['page'] > 1)<a href="{{ request()->fullUrlWithQuery(['tracker_page' => $analytics['trackers']['page'] - 1]) }}#analytics">{{ __('Previous') }}</a>@endif
        @if($analytics['trackers']['page'] < $analytics['trackers']['last_page'])<a href="{{ request()->fullUrlWithQuery(['tracker_page' => $analytics['trackers']['page'] + 1]) }}#analytics">{{ __('Next') }}</a>@endif
    </details>
</section>
