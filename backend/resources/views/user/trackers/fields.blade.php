<x-user.field name="title" label="Title" :value="$tracker['title'] ?? ''" required maxlength="150" />
<x-user.field name="description" label="Description" :value="$tracker['description'] ?? ''" maxlength="5000" />
<x-user.field name="target_date" type="date" label="Target date" :value="$tracker['target_date'] ?? null" />
<label>{{ __('Visibility') }} <select name="visibility">
    @foreach(['private', 'public'] as $value)<option value="{{ $value }}" @selected(($tracker['visibility'] ?? 'private') === $value)>{{ __(ucfirst($value)) }}</option>@endforeach
</select></label>
@if(!$tracker)
    <div x-data="{ type: 'journey', rule: 'daily' }">
        <label>{{ __('Type') }} <select name="type" x-model="type"><option value="journey">{{ __('Journey') }}</option><option value="habit">{{ __('Habit') }}</option></select></label>
        <fieldset x-show="type === 'habit'" :disabled="type !== 'habit'">
            <label>{{ __('Schedule') }} <select name="schedule[rule_type]" x-model="rule">
                @foreach(['daily', 'weekdays', 'frequency'] as $value)<option value="{{ $value }}">{{ __(ucfirst($value)) }}</option>@endforeach
            </select></label>
            <fieldset x-show="rule === 'weekdays'" :disabled="rule !== 'weekdays'">
                @foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $day => $label)
                    <label><input type="checkbox" name="schedule[weekdays][]" value="{{ $day }}"> {{ __($label) }}</label>
                @endforeach
            </fieldset>
            <fieldset x-show="rule === 'frequency'" :disabled="rule !== 'frequency'">
                <select name="schedule[frequency_period]" aria-label="{{ __('Period') }}"><option value="week">{{ __('Week') }}</option><option value="month">{{ __('Month') }}</option></select>
                <x-user.field name="schedule[target_count]" type="number" label="Target" min="1" value="1" />
            </fieldset>
        </fieldset>
    </div>
@endif
