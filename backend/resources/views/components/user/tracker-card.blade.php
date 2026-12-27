@props(['tracker', 'addEntry' => false, 'public' => false])
@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $typeLabel = match ($tracker['type']) { 'habit' => $t('Habit', 'عادة'), default => $t('Journey', 'رحلة') };
    $status = ($tracker['archived'] ?? false) ? 'archived' : ($tracker['status'] ?? 'active');
    $statusLabel = match ($status) { 'completed' => $t('Completed', 'مكتمل'), 'archived' => $t('Archived', 'مؤرشف'), default => $t('Active', 'نشط') };
    $category = $tracker['category'] ? ($ar ? $tracker['category']['name_ar'] : $tracker['category']['name_en']) : null;
    $href = route($public ? 'pages.public-tracker' : 'pages.tracker', $tracker['id']).($addEntry ? '#add-entry' : '');
    $hp = $tracker['habit_progress'] ?? null;
    $pickerDisabled = $addEntry && $tracker['type'] === 'habit' && !($tracker['can_check_in'] ?? false);
    $owner = !$public && ($tracker['owner'] ?? false);
    $canAdd = $owner && $status === 'active' && ($tracker['type'] !== 'habit' || ($tracker['can_check_in'] ?? false));
    $coverIcon = match (strtolower($tracker['category']['name_en'] ?? '')) {
        'reading' => 'menu_book', 'fitness' => 'directions_run', 'programming' => 'code', 'habits', 'wellness' => 'spa',
        default => $tracker['type'] === 'habit' ? 'spa' : 'track_changes',
    };
    $periodStatus = fn ($s) => match ($s) {
        'completed' => $t('Completed', 'مكتمل'),
        'partial' => $t('Partial', 'جزئي'),
        'missed' => $t('Missed', 'فائت'),
        'in_progress' => $t('In progress', 'قيد التقدم'),
        default => $t('Upcoming', 'قادم'),
    };
@endphp
<article class="tracker-card">
    <div class="tracker-card-cover"><span class="icon" aria-hidden="true">{{ $coverIcon }}</span></div>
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
        <div class="tracker-card-meta"><span class="tracker-status-button {{ $status === 'completed' ? 'is-completed' : '' }}"><span class="icon" aria-hidden="true">{{ $status === 'completed' ? 'check_circle' : ($status === 'archived' ? 'archive' : 'radio_button_unchecked') }}</span>{{ $statusLabel }}</span><span>{{ $typeLabel }} · {{ match ($tracker['visibility'] ?? 'private') { 'public' => $t('Public', 'عام'), 'members_only' => $t('Members only', 'للأعضاء فقط'), default => $t('Private', 'خاص') } }}</span></div>
        @if(!$addEntry && $owner && $tracker['type'] === 'habit' && ($tracker['can_check_in'] ?? false))
            <form method="post" action="{{ route('pages.check-in', $tracker['id']) }}">
                @csrf
                <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="activity_date" value="{{ $tracker['local_today'] }}">
                <button class="tracker-status-button" type="submit"><span class="icon" aria-hidden="true">check_circle</span>{{ $t('Check in', 'تم اليوم') }}</button>
            </form>
        @endif
        @if($canAdd || $pickerDisabled)
            <div class="tracker-card-actions">
                @if($pickerDisabled)
                    <button class="btn-tactile-green tracker-card-add-entry" type="button" disabled>{{ $t('Add Entry', 'إضافة تقدم') }}</button>
                @else
                    <a class="btn-tactile-green tracker-card-add-entry" href="{{ route('pages.tracker', $tracker['id']) }}#add-entry"><span class="icon" aria-hidden="true">add</span>{{ $t('Add Entry', 'إضافة تقدم') }}</a>
                @endif
            </div>
        @endif
    </div>
    <div class="tracker-card-footer">
        <span>@if(isset($tracker['day'])){{ $t('Day', 'اليوم') }} <bdi>{{ $tracker['day'] }}</bdi>@if($tracker['entry_count'] !== null) · @endif @endif
        @if($tracker['entry_count'] !== null){{ $tracker['entry_count'] }} {{ $t($tracker['entry_count'] === 1 ? 'entry' : 'entries', 'إدخال') }}@endif</span>
        @unless($pickerDisabled)<a class="tracker-view-details" href="{{ route($public ? 'pages.public-tracker' : 'pages.tracker', $tracker['id']) }}">{{ $t('View Details', 'عرض التفاصيل') }} <span class="icon" aria-hidden="true">{{ $ar ? 'arrow_back' : 'arrow_forward' }}</span></a>@endunless
    </div>
</article>
