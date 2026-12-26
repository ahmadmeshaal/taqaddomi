@props(['tracker', 'addEntry' => false, 'public' => false])
@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $typeLabel = match ($tracker['type']) { 'habit' => $t('Habit', 'عادة'), default => $t('Journey', 'رحلة') };
    $statusLabel = match ($tracker['status'] ?? 'active') { 'completed' => $t('Completed', 'مكتمل'), 'archived' => $t('Archived', 'مؤرشف'), default => $t('Active', 'نشط') };
    $category = $tracker['category'] ? ($ar ? $tracker['category']['name_ar'] : $tracker['category']['name_en']) : null;
    $href = route($public ? 'pages.public-tracker' : 'pages.tracker', $tracker['id']).($addEntry ? '#add-entry' : '');
    $hp = $tracker['habit_progress'] ?? null;
    $pickerDisabled = $addEntry && $tracker['type'] === 'habit' && !($tracker['can_check_in'] ?? false);
    $periodStatus = fn ($s) => match ($s) {
        'completed' => $t('Completed', 'مكتمل'),
        'partial' => $t('Partial', 'جزئي'),
        'missed' => $t('Missed', 'فائت'),
        'in_progress' => $t('In progress', 'قيد التقدم'),
        default => $t('Upcoming', 'قادم'),
    };
@endphp
<article class="tracker-card">
    <div class="tracker-card-cover"><span class="icon" aria-hidden="true">{{ $tracker['type'] === 'habit' ? 'spa' : (($tracker['category']['name_en'] ?? null) === 'Reading' ? 'menu_book' : 'track_changes') }}</span></div>
    <div class="tracker-card-content">
        @if($category)<span class="tracker-card-category">{{ $category }}</span>@endif
        <h2>@if($pickerDisabled){{ $tracker['title'] }}@else<a href="{{ $href }}">{{ $tracker['title'] }}</a>@endif</h2>
        @if(!empty($tracker['description']))<p>{{ $tracker['description'] }}</p>@endif
        @if($hp)
            <small class="habit-card-progress">
                @if(($hp['state'] ?? null) === 'paused')
                    {{ $t('Scoring paused', 'الحساب متوقف مؤقتًا') }}
                @elseif(!empty($hp['period']))
                    {{ $periodStatus($hp['period']['status'] ?? '') }}
                    @if($hp['period']['required_attempts'] !== null) · <bdi>{{ $hp['period']['eligible_attempts'] }} / {{ $hp['period']['required_attempts'] }}</bdi>@endif
                @else
                    {{ $t('No effective schedule', 'لا يوجد جدول فعّال') }}
                @endif
                @if(!empty($hp['streak'])) · {{ $t('Current streak', 'السلسلة الحالية') }} <bdi>{{ $hp['streak']['current'] }}</bdi>@endif
            </small>
        @endif
        @if($pickerDisabled)
            <button class="today-tracker-action" type="button" disabled>{{ $t('Add entry', 'إضافة تقدم') }}</button>
        @elseif($addEntry)
            <a class="today-tracker-action" href="{{ $href }}"><span class="icon" aria-hidden="true">add</span>{{ $t('Add entry', 'إضافة تقدم') }}</a>
        @elseif(!$public && $tracker['type'] === 'habit' && ($tracker['can_check_in'] ?? false))
            <form method="post" action="{{ route('pages.check-in', $tracker['id']) }}">
                @csrf
                <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="activity_date" value="{{ $tracker['local_today'] }}">
                <button class="today-tracker-action" type="submit">{{ $t('Check in', 'تم اليوم') }}</button>
            </form>
        @endif
    </div>
    <div class="tracker-card-footer">
        <span>{{ $statusLabel }}</span>
        <span>{{ match ($tracker['visibility'] ?? 'private') { 'public' => $t('Public', 'عام'), 'members_only' => $t('Members only', 'للأعضاء فقط'), default => $t('Private', 'خاص') } }}</span>
        <span>{{ $typeLabel }}</span>
        @if(isset($tracker['day']))<span>{{ $t('Day', 'اليوم') }} <bdi>{{ $tracker['day'] }}</bdi></span>@endif
        @if($tracker['entry_count'] !== null)<span>{{ $tracker['entry_count'] }} {{ $t($tracker['entry_count'] === 1 ? 'entry' : 'entries', 'إدخال') }}</span>@endif
    </div>
</article>
