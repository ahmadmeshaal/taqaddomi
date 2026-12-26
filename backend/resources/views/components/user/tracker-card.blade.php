@props(['tracker', 'addEntry' => false, 'public' => false])
@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $typeLabel = match ($tracker['type']) { 'habit' => $t('Habit', 'عادة'), default => $t('Journey', 'رحلة') };
    $statusLabel = match ($tracker['status'] ?? 'active') { 'completed' => $t('Completed', 'مكتمل'), 'archived' => $t('Archived', 'مؤرشف'), default => $t('Active', 'نشط') };
    $category = $tracker['category'] ? ($ar ? $tracker['category']['name_ar'] : $tracker['category']['name_en']) : null;
    $href = route($public ? 'pages.public-tracker' : 'pages.tracker', $tracker['id']).($addEntry ? '#add-entry' : '');
    $hp = $tracker['habit_progress'] ?? null;
    $periodStatus = fn ($s) => match ($s) {
        'completed' => $t('Completed', 'مكتمل'),
        'partial' => $t('Partial', 'جزئي'),
        'missed' => $t('Missed', 'فائت'),
        'in_progress' => $t('In progress', 'قيد التقدم'),
        default => $t('Upcoming', 'قادم'),
    };
@endphp
<article class="tracker-card">
    <span class="today-tracker-icon"><span class="icon" aria-hidden="true">{{ $tracker['type'] === 'habit' ? 'spa' : 'track_changes' }}</span></span>
    <div class="tracker-card-copy">
        <h2><a href="{{ $href }}">{{ $tracker['title'] }}</a></h2>
        <small>{{ $typeLabel }} · {{ $statusLabel }}@if($category) · {{ $category }}@endif</small>
        @if($tracker['entry_count'] !== null)<small>{{ $tracker['entry_count'] }} {{ $t($tracker['entry_count'] === 1 ? 'entry' : 'entries', 'إدخال') }}</small>@endif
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
    </div>
    @if($addEntry)
        <a class="today-tracker-action" href="{{ $href }}"><span class="icon" aria-hidden="true">add</span>{{ $t('Add entry', 'إضافة تقدم') }}</a>
    @endif
</article>
