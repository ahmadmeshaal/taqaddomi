<form method="post" enctype="multipart/form-data" action="{{ $entry ? route('pages.entries.update', [$tracker['id'], $entry['id']]) : route('pages.entries.create', $tracker['id']) }}">
    @csrf
    @if($entry) @method('PATCH') @else <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}"> @endif
    <x-user.field name="title" label="Title" :value="$entry['title'] ?? ''" maxlength="150" />
    <label>{{ __('Entry') }} <textarea name="content" maxlength="20000">{{ old('content', $entry['content'] ?? '') }}</textarea></label>
    <x-user.field name="activity_date" type="date" label="Date" :value="$entry['activity_date'] ?? $tracker['local_today']" required />
    <x-user.field name="duration_minutes" type="number" label="Minutes" :value="$entry['duration_minutes'] ?? null" min="1" max="1440" />
    @php($existingLink = collect($entry['attachments'] ?? [])->firstWhere('type', 'link')['url'] ?? '')
    <x-user.field name="link" type="url" label="Link" :value="$existingLink" :data-original-entry-link="$entry ? $existingLink : null" maxlength="2048" dir="ltr" />
    <label>{{ __('Attachments') }} <input type="file" name="files[]" multiple accept="image/*,video/*"></label>
    @foreach($entry['attachments'] ?? [] as $attachment)
        @continue($attachment['type'] === 'link')
        <label><input type="checkbox" name="remove_attachments[]" value="{{ $attachment['id'] }}"> {{ __('Remove attachment') }} {{ $loop->iteration }}</label>
    @endforeach
    <label>{{ __('Visibility') }} <select name="visibility"><option value="private">{{ __('Private') }}</option>
        @if($tracker['can_share_entries'])<option value="public" @selected(($entry['visibility'] ?? null) === 'public')>{{ __('Public') }}</option>@endif
    </select></label>
    <button class="primary">{{ __('Save entry') }}</button>
</form>
