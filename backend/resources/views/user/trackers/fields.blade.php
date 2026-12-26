@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $schedule = $tracker['pending_schedule'] ?? $tracker['schedule'] ?? null;
    $initialType = $tracker['type'] ?? 'journey';
    $initialRule = $schedule['rule_type'] ?? 'daily';
    $selectedWeekdays = array_map('intval', $schedule['weekdays'] ?? []);
    $selectedTags = collect($tracker['tags'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->all();
    $canPublic = ($canShare ?? false) || (($tracker['visibility'] ?? 'private') === 'public');
@endphp
<div class="settings-stack" x-data="{ type: '{{ $initialType }}', rule: '{{ $initialRule }}' }">
<x-user.field name="title" :label="$t('Title', 'العنوان')" :value="$tracker['title'] ?? ''" required maxlength="150" />
<x-user.field name="description" :label="$t('Description', 'الوصف')" :value="$tracker['description'] ?? ''" maxlength="5000" />
<div x-show="type === 'journey'">
    <x-user.field name="target_date" type="date" :label="$t('Target date', 'تاريخ الهدف')" :value="$tracker['target_date'] ?? null" x-bind:disabled="type !== 'journey'" />
</div>
@if(isset($categories) && $categories->isNotEmpty())
    <label>{{ $t('Category', 'الفئة') }} <select name="category_id">
        <option value="">{{ $t('None', 'بدون') }}</option>
        @foreach($categories as $category)
            <option value="{{ $category->id }}" @selected(($tracker['category']['id'] ?? null) === $category->id)>{{ $ar ? $category->name_ar : $category->name_en }}</option>
        @endforeach
    </select></label>
@endif
@if(isset($tags) && $tags->isNotEmpty())
    <fieldset class="settings-stack">
        <legend>{{ $t('Tags', 'الوسوم') }}</legend>
        @foreach($tags as $tag)
            <label class="checkbox-row"><input type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" @checked(in_array($tag->id, $selectedTags, true))> {{ $tag->name }}</label>
        @endforeach
    </fieldset>
@endif
<label>{{ $t('Visibility', 'الظهور') }} <select name="visibility">
    <option value="private" @selected(($tracker['visibility'] ?? 'private') === 'private')>{{ $t('Private', 'خاص') }}</option>
    @if($canPublic)
        <option value="public" @selected(($tracker['visibility'] ?? 'private') === 'public')>{{ $t('Public', 'عام') }}</option>
    @endif
</select></label>
    @if(!$tracker)
        <label>{{ $t('Type', 'النوع') }} <select name="type" x-model="type"><option value="journey">{{ $t('Journey', 'رحلة') }}</option><option value="habit">{{ $t('Habit', 'عادة') }}</option></select></label>
    @endif
    @if(!$tracker || $initialType === 'habit')
        <fieldset x-show="type === 'habit'" :disabled="type !== 'habit'">
            <label>{{ $t('Schedule', 'الجدول') }} <select name="schedule[rule_type]" x-model="rule">
                @foreach(['daily' => $t('Daily', 'يومي'), 'weekdays' => $t('Weekdays', 'أيام محددة'), 'frequency' => $t('Frequency', 'تكرار دوري')] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select></label>
            <fieldset x-show="rule === 'weekdays'" :disabled="rule !== 'weekdays'">
                @foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $day => $label)
                    <label class="checkbox-row"><input type="checkbox" name="schedule[weekdays][]" value="{{ $day }}" @checked(in_array($day, $selectedWeekdays, true))> {{ __($label) }}</label>
                @endforeach
            </fieldset>
            <fieldset x-show="rule === 'frequency'" :disabled="rule !== 'frequency'">
                <select name="schedule[frequency_period]" aria-label="{{ $t('Period', 'الفترة') }}">
                    <option value="week" @selected(($schedule['frequency_period'] ?? 'week') === 'week')>{{ $t('Week', 'أسبوع') }}</option>
                    <option value="month" @selected(($schedule['frequency_period'] ?? 'week') === 'month')>{{ $t('Month', 'شهر') }}</option>
                </select>
                <x-user.field name="schedule[target_count]" type="number" :label="$t('Target', 'الهدف')" min="1" :value="$schedule['target_count'] ?? 1" />
            </fieldset>
        </fieldset>
    @endif
</div>
