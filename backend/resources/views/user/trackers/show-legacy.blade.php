<x-user.layout :title="$tracker['title']">
    <article class="user-card">
        <h1>{{ $tracker['title'] }}</h1><p>{{ $tracker['description'] }}</p>
        @if($tracker['can_check_in'] ?? false)
            <form method="post" action="{{ route('pages.check-in', $tracker['id']) }}">
                @csrf <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="activity_date" value="{{ $tracker['local_today'] }}"><button>{{ __('Check in today') }}</button>
            </form>
        @endif
        @if($tracker['owner'])
            <details><summary>{{ __('Edit tracker') }}</summary>
                <form method="post" action="{{ route('pages.trackers.update', $tracker['id']) }}">
                    @csrf @method('PATCH') @include('user.trackers.fields') <button>{{ __('Save changes') }}</button>
                </form>
            </details>
            @foreach($tracker['archived'] ? ['restore'] : [$tracker['status'] === 'completed' ? 'reopen' : 'complete', 'archive'] as $action)
                <form method="post" action="{{ route('pages.trackers.transition', [$tracker['id'], $action]) }}">@csrf<button>{{ __(ucfirst($action)) }}</button></form>
            @endforeach
        @endif
        <h2>{{ __('Calendar') }}</h2>
        <form method="get"><label>{{ __('Month') }} <input type="month" name="month" value="{{ $calendar['month'] }}" min="{{ $calendar['minimum_month'] }}" max="{{ $calendar['maximum_month'] }}"></label><button>{{ __('Apply') }}</button></form>
        <ul class="grid grid-cols-4 sm:grid-cols-7 gap-2">
            @foreach($calendar['days'] as $day)
                <li><a href="{{ request()->fullUrlWithQuery(['date' => $day['date'], 'page' => 1]) }}">{{ $day['date'] }} ({{ $day['entry_count'] }})</a></li>
            @endforeach
        </ul>
        <h2>{{ __('Entries') }}</h2>
        @forelse($entries as $entry)
            <section><h3>{{ $entry['title'] ?? $entry['activity_date'] }}</h3><time>{{ $entry['activity_date'] }}</time><p>{{ $entry['content'] }}</p>
                @foreach($entry['attachments'] as $asset)
                    @if($asset['type'] === 'image')<img loading="lazy" src="{{ $asset['url'] }}" alt="{{ $entry['title'] }}">
                    @elseif($asset['type'] === 'video')<video controls preload="metadata" src="{{ $asset['url'] }}"></video>
                    @else<a href="{{ $asset['url'] }}" rel="noreferrer">{{ __('Link') }}</a>@endif
                @endforeach
                @if($entry['editable'])
                    <details><summary>{{ __('Edit entry') }}</summary>@include('user.trackers.entry-form')</details>
                    <details><summary>{{ __('Delete entry') }}</summary><form method="post" action="{{ route('pages.entries.remove', [$tracker['id'], $entry['id']]) }}">@csrf @method('DELETE')<button>{{ __('Confirm deletion') }}</button></form></details>
                @endif
            </section>
        @empty <p>{{ __('No entries found.') }}</p> @endforelse
        {{ $entries->links() }}
        @if($tracker['owner'] && !$tracker['archived'] && $tracker['status'] === 'active')
            <section id="add-entry"><h2>{{ __('Add entry') }}</h2>@include('user.trackers.entry-form', ['entry' => null])</section>
        @endif
    </article>
</x-user.layout>
