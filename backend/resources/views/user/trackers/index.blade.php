@php
    $ar = app()->isLocale('ar');
    $t = fn ($en, $a) => $ar ? $a : $en;
    $addEntry = (bool) $addEntry;
    $typeLabel = fn ($type) => match ($type) { 'habit' => $t('Habit', 'عادة'), default => $t('Journey', 'رحلة') };
    $statusLabel = fn ($status) => match ($status) { 'completed' => $t('Completed', 'مكتمل'), 'archived' => $t('Archived', 'مؤرشف'), default => $t('Active', 'نشط') };
    $filter = fn ($key, $default = null) => request($key, $default);
@endphp
<x-user.app :title="$addEntry ? $t('Add entry', 'إضافة تقدم') : $t('My Trackers', 'متتبعاتي')" :current="$addEntry ? '' : 'my-trackers'">
<div class="trackers-page">
    <div class="profile-page-heading">
        <div>
            <span class="profile-eyebrow">{{ $t('KEEP TRACK', 'تابع تقدمك') }}</span>
            <h1>{{ $addEntry ? $t('Add entry', 'إضافة تقدم') : $t('My Trackers', 'متتبعاتي') }}</h1>
            <p>{{ $addEntry ? $t('Choose a tracker to add today’s progress to.', 'اختر متتبعاً لإضافة تقدم اليوم إليه.') : $t('Keep track of your journeys and habits.', 'تابع رحلاتك وعاداتك في مكان واحد.') }}</p>
        </div>
        @unless($addEntry)
            <button class="btn-tactile-green" type="button" onclick="document.getElementById('create-tracker').showModal()"><span class="icon" aria-hidden="true">add</span>{{ $t('Create New Tracker', 'إنشاء متتبع جديد') }}</button>
        @endunless
    </div>

    <form method="get" class="profile-panel tracker-filters" role="search" aria-label="{{ $t('Filter trackers', 'تصفية المتتبعات') }}">
        <label class="tracker-search"><span class="icon" aria-hidden="true">search</span>
            <input type="search" name="q" value="{{ $filter('q') }}" maxlength="150" placeholder="{{ $t('Search trackers', 'ابحث في المتتبعات') }}">
        </label>
        <label>{{ $t('Tracker type', 'نوع المتتبع') }}
            <select name="type">
                @foreach(['all' => $t('All types', 'كل الأنواع'), 'journey' => $t('Journey', 'رحلة'), 'habit' => $t('Habit', 'عادة')] as $value => $label)
                    <option value="{{ $value }}" @selected($filter('type', 'all') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ $t('Status', 'الحالة') }}
            <select name="status">
                @foreach(['all' => $t('All', 'الكل'), 'active' => $t('Active', 'نشط'), 'completed' => $t('Completed', 'مكتمل'), 'archived' => $t('Archived', 'مؤرشف')] as $value => $label)
                    <option value="{{ $value }}" @selected($filter('status', 'all') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ $t('Sort', 'الترتيب') }}
            <select name="sort">
                @foreach(['recent' => $t('Newest', 'الأحدث'), 'oldest' => $t('Oldest', 'الأقدم'), 'title' => $t('Title', 'الاسم')] as $value => $label)
                    <option value="{{ $value }}" @selected($filter('sort', 'recent') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="btn-tactile-white" type="submit">{{ $t('Apply', 'تطبيق') }}</button>
    </form>

    @if($trackers->isEmpty())
        <section class="profile-panel">
            <p class="people-empty">{{ $t('No trackers found', 'لا توجد متتبعات') }}</p>
        </section>
    @else
        <div class="tracker-grid">
            @foreach($trackers as $tracker)
                @php
                    $category = $tracker['category'] ? ($ar ? $tracker['category']['name_ar'] : $tracker['category']['name_en']) : null;
                    $href = route('pages.tracker', $tracker['id']).($addEntry ? '#add-entry' : '');
                @endphp
                <article class="tracker-card">
                    <span class="today-tracker-icon"><span class="icon" aria-hidden="true">{{ $tracker['type'] === 'habit' ? 'spa' : 'track_changes' }}</span></span>
                    <div class="tracker-card-copy">
                        <h2><a href="{{ $href }}">{{ $tracker['title'] }}</a></h2>
                        <small>{{ $typeLabel($tracker['type']) }} · {{ $statusLabel($tracker['status'] ?? 'active') }}@if($category) · {{ $category }}@endif</small>
                        @if($tracker['entry_count'] !== null)<small>{{ $tracker['entry_count'] }} {{ $t($tracker['entry_count'] === 1 ? 'entry' : 'entries', 'إدخال') }}</small>@endif
                    </div>
                    @if($addEntry)
                        <a class="today-tracker-action" href="{{ $href }}"><span class="icon" aria-hidden="true">add</span>{{ $t('Add entry', 'إضافة تقدم') }}</a>
                    @endif
                </article>
            @endforeach
        </div>

        <nav class="tracker-pager" aria-label="{{ $t('Pagination', 'الترقيم') }}">
            @if($trackers->previousPageUrl())<a class="btn-tactile-white" href="{{ $trackers->previousPageUrl() }}">{{ $t('Previous', 'السابق') }}</a>@endif
            <span>{{ $trackers->currentPage() }} / {{ $trackers->lastPage() }}</span>
            @if($trackers->nextPageUrl())<a class="btn-tactile-white" href="{{ $trackers->nextPageUrl() }}">{{ $t('Next', 'التالي') }}</a>@endif
        </nav>
    @endif

    @unless($addEntry)
        <dialog id="create-tracker" class="profile-editor-dialog" aria-labelledby="create-tracker-title">
            <div class="editor-heading">
                <h2 id="create-tracker-title">{{ $t('Create New Tracker', 'إنشاء متتبع جديد') }}</h2>
                <button type="button" class="editor-close" aria-label="{{ $t('Close', 'إغلاق') }}" onclick="this.closest('dialog').close()">×</button>
            </div>
            <form method="post" action="{{ route('pages.trackers.create') }}" class="settings-stack">
                @csrf
                @include('user.trackers.fields', ['tracker' => null])
                <button class="btn-tactile-green" type="submit">{{ $t('Save', 'حفظ') }}</button>
            </form>
        </dialog>
    @endunless
</div>
</x-user.app>
