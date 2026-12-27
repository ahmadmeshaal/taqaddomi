@php($t = fn ($en, $ar) => app()->isLocale('ar') ? $ar : $en)
<form class="entry-composer-form" method="post" enctype="multipart/form-data" action="{{ $entry ? route('pages.entries.update', [$tracker['id'], $entry['id']]) : route('pages.entries.create', $tracker['id']) }}">
    @csrf
    @if($entry) @method('PATCH') @else <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}"> @endif
    @unless($entry)
        <div class="entry-composer-picker"><span class="tracker-dot" aria-hidden="true"></span><strong>{{ $tracker['title'] }}</strong><a href="{{ route('pages.add-entry') }}">{{ $t('Change tracker', 'تغيير المتتبع') }} <span class="icon" aria-hidden="true">expand_more</span></a></div>
    @endunless
    <label class="entry-composer-field">{{ $t('Description', 'الوصف') }} <textarea name="content" rows="5" maxlength="20000" placeholder="{{ $t('What did you work on today?', 'على ماذا عملت اليوم؟') }}">{{ old('content', $entry['content'] ?? '') }}</textarea></label>
    <x-user.field name="title" :label="$t('Title (optional)', 'العنوان (اختياري)')" :value="$entry['title'] ?? ''" maxlength="150" />
    <div class="entry-composer-dates">
        <x-user.field name="activity_date" type="date" :label="$t('Date', 'التاريخ')" :value="$entry['activity_date'] ?? $tracker['local_today']" required />
        <x-user.field name="duration_minutes" type="number" :label="$t('Minutes (optional)', 'الدقائق (اختياري)')" :value="$entry['duration_minutes'] ?? null" min="1" max="1440" />
    </div>
    @php($existingLink = collect($entry['attachments'] ?? [])->firstWhere('type', 'link')['url'] ?? '')
    <div class="entry-composer-attachments">
        <label class="entry-composer-field"><span><span class="icon" aria-hidden="true">photo_camera</span> {{ $t('Photo / Video', 'صورة / فيديو') }}</span><input type="file" name="files[]" multiple accept="image/*,video/*"></label>
        <x-user.field name="link" type="url" :label="$t('Link', 'رابط')" :value="$existingLink" :data-original-entry-link="$entry ? $existingLink : null" maxlength="2048" dir="ltr" />
    </div>
    @foreach($entry['attachments'] ?? [] as $attachment)
        @continue($attachment['type'] === 'link')
        <label class="entry-composer-remove"><input type="checkbox" name="remove_attachments[]" value="{{ $attachment['id'] }}"> {{ $t('Remove attachment', 'إزالة المرفق') }} {{ $loop->iteration }}</label>
    @endforeach
    <label class="entry-composer-visibility"><span class="icon" aria-hidden="true">{{ $tracker['can_share_entries'] ? 'public' : 'lock' }}</span><span>{{ $t('Visibility', 'الخصوصية') }}</span><select name="visibility"><option value="private" @selected(old('visibility', $entry['visibility'] ?? 'private') === 'private')>{{ $t('Private', 'خاص') }}</option>
        @if($tracker['can_share_entries'])<option value="public" @selected(old('visibility', $entry['visibility'] ?? 'private') === 'public')>{{ $t('Public', 'عام') }}</option>@endif
    </select></label>
    <footer class="entry-composer-actions">
        @unless($entry)<button class="btn-tactile-white" type="button" onclick="this.closest('dialog').close()">{{ $t('Cancel', 'إلغاء') }}</button>@endunless
        <button class="primary btn-tactile-green" type="submit">{{ $entry ? $t('Save changes', 'حفظ التعديلات') : $t('Save & Celebrate!', 'احفظ واحتفل!') }}</button>
    </footer>
</form>
