@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $schedule = $tracker['pending_schedule'] ?? $tracker['schedule'] ?? null;
    $oldScalar = fn ($key, $default) => is_scalar(old($key, $default)) ? old($key, $default) : $default;
    $initialType = $tracker['type'] ?? $oldScalar('type', 'journey');
    $initialRule = $oldScalar('schedule.rule_type', $schedule['rule_type'] ?? 'daily');
    $selectedWeekdays = array_map('intval', array_filter((array) old('schedule.weekdays', $schedule['weekdays'] ?? []), 'is_scalar'));
    $selectedTags = array_map('intval', array_filter((array) old('tag_ids', collect($tracker['tags'] ?? [])->pluck('id')->all()), 'is_scalar'));
    $selectedCategory = (string) $oldScalar('category_id', $tracker['category']['id'] ?? '');
    $selectedVisibility = $oldScalar('visibility', $tracker['visibility'] ?? 'private');
    $canPublic = ($canShare ?? false) || (($tracker['visibility'] ?? 'private') === 'public');
    $title = (string) $oldScalar('title', $tracker['title'] ?? '');
    $description = (string) $oldScalar('description', $tracker['description'] ?? '');
    $targetDate = old('target_date', $tracker['target_date'] ?? null);
    $scheduleEditable = $tracker && $initialType === 'habit' && !($tracker['archived'] ?? false) && ($tracker['status'] ?? 'active') === 'active';
@endphp
<div class="tracker-form-fields" x-data="{ type: @js($initialType), rule: @js($initialRule), title: @js($title) }">
    @if($tracker)
        <div class="tracker-field">
            <label for="edit-tracker-name">{{ $t('Tracker title', 'عنوان المتتبع') }}</label>
            <input id="edit-tracker-name" name="title" type="text" value="{{ $title }}" maxlength="150" required @error('title') aria-invalid="true" @enderror>
            @error('title')<p role="alert">{{ $message }}</p>@enderror
        </div>
        @if(isset($categories) && $categories->isNotEmpty())
            <div class="tracker-field"><label for="edit-tracker-category">{{ $t('Category', 'الفئة') }}</label>
                <select id="edit-tracker-category" name="category_id">
                    <option value="">{{ $t('None', 'بلا فئة') }}</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected($selectedCategory === (string) $category->id)>{{ $ar ? $category->name_ar : $category->name_en }}</option>
                    @endforeach
                </select>
            </div>
            @error('category_id')<p role="alert">{{ $message }}</p>@enderror
        @endif
        <div class="tracker-field"><label>{{ $t('Tracking format', 'نوع المتتبع') }}</label><div class="tracker-readonly">{{ $initialType === 'habit' ? $t('Habit', 'عادة') : $t('Journey', 'رحلة') }}</div></div>
        <div class="tracker-field"><label for="edit-tracker-visibility">{{ $t('Visibility', 'الخصوصية') }}</label>
            <select id="edit-tracker-visibility" name="visibility">
                <option value="private" @selected($selectedVisibility === 'private')>{{ $t('Private', 'خاص') }}</option>
                @if($canPublic)<option value="public" @selected($selectedVisibility === 'public')>{{ $t('Public', 'عام') }}</option>@endif
            </select>
        </div>
        @error('visibility')<p role="alert">{{ $message }}</p>@enderror
        <div class="tracker-field"><label for="edit-tracker-description">{{ $t('Intention', 'النية') }}</label>
            <textarea id="edit-tracker-description" name="description" rows="3" maxlength="5000" placeholder="{{ $t('What motivates you?', 'ما الذي يحفزك؟') }}">{{ $description }}</textarea>
        </div>
        @error('description')<p role="alert">{{ $message }}</p>@enderror
        <div class="edit-tracker-dates">
            <div class="tracker-field"><label>{{ $t('Start date', 'تاريخ البدء') }}</label><div class="tracker-readonly">{{ $tracker['start_date'] }}</div></div>
            @if($initialType === 'journey')<div class="tracker-field"><label for="edit-tracker-target-date">{{ $t('Target date', 'تاريخ الهدف') }}</label><input id="edit-tracker-target-date" name="target_date" type="date" value="{{ $targetDate }}"></div>@endif
        </div>
        @if($initialType === 'habit' || (isset($tags) && $tags->isNotEmpty()))
            <details class="additional-options"><summary>{{ $t('Additional options', 'خيارات إضافية') }}</summary><div class="additional-fields">
                @if($scheduleEditable)
                    <div class="tracker-field"><label for="edit-tracker-rule">{{ $t('Schedule', 'الجدول') }}</label>
                        <select id="edit-tracker-rule" name="schedule[rule_type]" x-model="rule">
                            @foreach(['daily' => $t('Daily', 'يومي'), 'weekdays' => $t('Weekdays', 'أيام الأسبوع'), 'frequency' => $t('Frequency', 'تكرار محدد')] as $value => $label)<option value="{{ $value }}" @selected($initialRule === $value)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <fieldset class="tracker-field" x-show="rule === 'weekdays'" x-cloak :disabled="rule !== 'weekdays'"><legend>{{ $t('Days', 'الأيام') }}</legend><div class="tag-options">
                        @foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $day => $label)
                            <label class="tracker-choice"><input class="tracker-choice-input" type="checkbox" name="schedule[weekdays][]" value="{{ $day }}" @checked(in_array($day, $selectedWeekdays, true))><span class="choice-chip"><span class="icon choice-marker" aria-hidden="true">check</span>{{ __($label) }}</span></label>
                        @endforeach
                    </div></fieldset>
                    <fieldset class="tracker-field frequency-options" x-show="rule === 'frequency'" x-cloak :disabled="rule !== 'frequency'"><legend>{{ $t('Frequency', 'التكرار') }}</legend>
                        <div><label for="edit-tracker-period">{{ $t('Period', 'الفترة') }}</label><select id="edit-tracker-period" name="schedule[frequency_period]"><option value="week" @selected(old('schedule.frequency_period', $schedule['frequency_period'] ?? 'week') === 'week')>{{ $t('Week', 'الأسبوع') }}</option><option value="month" @selected(old('schedule.frequency_period', $schedule['frequency_period'] ?? 'week') === 'month')>{{ $t('Month', 'الشهر') }}</option></select></div>
                        <x-user.field name="schedule[target_count]" type="number" :label="$t('Target', 'الهدف')" min="1" :value="$schedule['target_count'] ?? 1" />
                    </fieldset>
                @elseif($initialType === 'habit')
                    <div class="tracker-field"><label>{{ $t('Schedule', 'الجدول') }}</label><div class="tracker-readonly">{{ match ($schedule['rule_type'] ?? null) { 'weekdays' => $t('Weekdays', 'أيام الأسبوع'), 'frequency' => $t('Frequency', 'تكرار محدد'), default => $t('Daily', 'يومي') } }}</div></div>
                @endif
                @if(isset($tags) && $tags->isNotEmpty())
                    <fieldset class="tracker-field"><legend>{{ $t('Tags', 'الوسوم') }}</legend><div class="tag-options tracker-tag-options">
                        @foreach($tags as $tag)<label class="tracker-choice"><input class="tracker-choice-input" type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" @checked(in_array($tag->id, $selectedTags, true))><span class="choice-chip"><span class="icon choice-marker" aria-hidden="true">check</span>{{ $tag->name }}</span></label>@endforeach
                    </div></fieldset>
                @endif
            </div></details>
        @endif
    @else
    <div class="tracker-field">
        <div class="field-label-row">
            <label for="user-title">{{ $t('Tracker Title', 'عنوان المتتبع') }} <span aria-hidden="true">*</span></label>
            <small dir="ltr" x-text="title.length + ' / 150'">{{ mb_strlen($title) }} / 150</small>
        </div>
        <input type="text" id="user-title" name="title" x-model="title" value="{{ $title }}" required maxlength="150"
            placeholder="{{ $t('e.g. Daily reading', 'مثال: القراءة اليومية') }}"
            @error('title') aria-invalid="true" aria-describedby="error-title" @enderror>
        @error('title')<p id="error-title" role="alert">{{ $message }}</p>@enderror
    </div>

    @if(isset($categories) && $categories->isNotEmpty())
        <fieldset class="tracker-field">
            <legend>{{ $t('Category', 'الفئة') }}</legend>
            <div class="category-options">
                @foreach(collect([['id' => '', 'name' => $t('None', 'بلا فئة')]])->concat($categories->map(fn ($category) => ['id' => $category->id, 'name' => $ar ? $category->name_ar : $category->name_en])) as $choice)
                    <label class="tracker-choice">
                        <input class="tracker-choice-input" type="radio" name="category_id" value="{{ $choice['id'] }}" @checked($selectedCategory === (string) $choice['id'])>
                        <span class="choice-chip"><span class="icon choice-marker" aria-hidden="true">check</span><span>{{ $choice['name'] }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('category_id')<p role="alert">{{ $message }}</p>@enderror
        </fieldset>
    @endif

    @if(!$tracker)
        <fieldset class="tracker-field">
            <legend>{{ $t('Tracking Format', 'نوع المتتبع') }} <span aria-hidden="true">*</span></legend>
            <div class="format-options">
                @foreach([
                    ['journey', 'flag', $t('Journey', 'رحلة'), $t('Progress toward a goal', 'التقدم نحو هدف'), $t('Record progress and celebrate milestones.', 'سجّل تقدمك واحتفل بإنجازاتك.')],
                    ['habit', 'repeat', $t('Habit', 'عادة'), $t('Build consistency', 'بناء الاستمرارية'), $t('Check in on your chosen schedule.', 'سجّل التزامك وفق جدولك.')],
                ] as [$value, $icon, $label, $subtitle, $help])
                    <label class="tracker-choice">
                        <input class="tracker-choice-input" type="radio" name="type" value="{{ $value }}" x-model="type" @checked($initialType === $value)>
                        <span class="format-card">
                            <span class="format-card-top"><span class="format-emoji icon" aria-hidden="true">{{ $icon }}</span><span class="format-title">{{ $label }}<small>{{ $subtitle }}</small></span><span class="format-check icon" aria-hidden="true">check</span></span>
                            <span class="format-description">{{ $help }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('type')<p role="alert">{{ $message }}</p>@enderror
        </fieldset>
    @endif

    @if(!$tracker || $initialType === 'habit')
        <fieldset class="tracker-field tracker-schedule" x-show="type === 'habit'" x-cloak :disabled="type !== 'habit'">
            <label for="tracker-schedule-rule">{{ $t('Schedule', 'الجدول') }}</label>
            <select id="tracker-schedule-rule" name="schedule[rule_type]" x-model="rule">
                @foreach(['daily' => $t('Daily', 'يومي'), 'weekdays' => $t('Weekdays', 'أيام الأسبوع'), 'frequency' => $t('Frequency', 'تكرار محدد')] as $value => $label)
                    <option value="{{ $value }}" @selected($initialRule === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <fieldset class="tracker-field weekday-options" x-show="rule === 'weekdays'" x-cloak :disabled="rule !== 'weekdays'">
                <legend>{{ $t('Days', 'الأيام') }}</legend>
                <div class="tag-options">
                    @foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $day => $label)
                        <label class="tracker-choice">
                            <input class="tracker-choice-input" type="checkbox" name="schedule[weekdays][]" value="{{ $day }}" @checked(in_array($day, $selectedWeekdays, true))>
                            <span class="choice-chip"><span class="icon choice-marker" aria-hidden="true">check</span>{{ __($label) }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset class="tracker-field frequency-options" x-show="rule === 'frequency'" x-cloak :disabled="rule !== 'frequency'">
                <div>
                    <label for="tracker-frequency-period">{{ $t('Period', 'الفترة') }}</label>
                    <select id="tracker-frequency-period" name="schedule[frequency_period]">
                        <option value="week" @selected(old('schedule.frequency_period', $schedule['frequency_period'] ?? 'week') === 'week')>{{ $t('Week', 'الأسبوع') }}</option>
                        <option value="month" @selected(old('schedule.frequency_period', $schedule['frequency_period'] ?? 'week') === 'month')>{{ $t('Month', 'الشهر') }}</option>
                    </select>
                </div>
                <x-user.field name="schedule[target_count]" type="number" :label="$t('Target', 'الهدف')" min="1" :value="$schedule['target_count'] ?? 1" />
            </fieldset>
        </fieldset>
    @endif

    <fieldset class="tracker-field">
        <legend>{{ $t('Privacy', 'الخصوصية') }} <span aria-hidden="true">*</span></legend>
        <div class="format-options privacy-options">
            @foreach([
                ['public', 'public', $t('Public', 'عام'), $t('Visible to others', 'مرئي للآخرين')],
                ['private', 'lock', $t('Private', 'خاص'), $t('Only visible to you', 'مرئي لك فقط')],
            ] as [$value, $icon, $label, $help])
                @continue($value === 'public' && !$canPublic)
                <label class="tracker-choice">
                    <input class="tracker-choice-input" type="radio" name="visibility" value="{{ $value }}" @checked($selectedVisibility === $value)>
                    <span class="format-card"><span class="format-card-top"><span class="format-emoji icon" aria-hidden="true">{{ $icon }}</span><span class="format-title">{{ $label }}<small>{{ $help }}</small></span><span class="format-check icon" aria-hidden="true">check</span></span></span>
                </label>
            @endforeach
        </div>
        @error('visibility')<p role="alert">{{ $message }}</p>@enderror
    </fieldset>

    <details class="additional-options" @if($description || $targetDate || $selectedTags || $errors->hasAny(['description', 'target_date', 'tag_ids', 'tag_ids.*'])) open @endif>
        <summary>{{ $t('Additional options', 'خيارات إضافية') }}</summary>
        <div class="additional-fields">
            <div class="tracker-field">
                <label for="user-description">{{ $t('Description', 'الوصف') }}</label>
                <textarea id="user-description" name="description" rows="2" maxlength="5000" placeholder="{{ $t('What motivates you?', 'ما الذي يحفزك؟') }}">{{ $description }}</textarea>
                @error('description')<p role="alert">{{ $message }}</p>@enderror
            </div>
            <div x-show="type === 'journey'" x-cloak>
                <x-user.field name="target_date" type="date" :label="$t('Target date', 'تاريخ الهدف')" :value="$targetDate" x-bind:disabled="type !== 'journey'" />
            </div>
            @if(isset($tags) && $tags->isNotEmpty())
                <fieldset class="tracker-field">
                    <legend>{{ $t('Tags', 'الوسوم') }}</legend>
                    <div class="tag-options tracker-tag-options">
                        @foreach($tags as $tag)
                            <label class="tracker-choice">
                                <input class="tracker-choice-input" type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" @checked(in_array($tag->id, $selectedTags, true))>
                                <span class="choice-chip"><span class="icon choice-marker" aria-hidden="true">check</span>{{ $tag->name }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('tag_ids')<p role="alert">{{ $message }}</p>@enderror
                    @error('tag_ids.*')<p role="alert">{{ $message }}</p>@enderror
                </fieldset>
            @endif
        </div>
    </details>
    @endif
</div>
