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

    @unless($addEntry)
    <nav class="tracker-status-tabs" aria-label="{{ $t('Status', 'الحالة') }}">
        @foreach(['all' => $t('All', 'الكل'), 'active' => $t('Active', 'نشط'), 'completed' => $t('Completed', 'مكتمل'), 'archived' => $t('Archived', 'مؤرشف')] as $value => $label)
            <a href="{{ request()->fullUrlWithQuery(['status' => $value, 'page' => 1]) }}" @if($filter('status', 'all') === $value) aria-current="page" @endif>{{ $label }} @if(isset($counts[$value])) <bdi>{{ $counts[$value] }}</bdi>@endif</a>
        @endforeach
    </nav>
    @endunless
    <details class="tracker-filter-options" @if(request()->hasAny(['q','type','visibility','category_id','tag_id','sort'])) open @endif>
    <summary>{{ $t('Search, filter and sort', 'البحث والتصفية والترتيب') }}</summary>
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
        @unless($addEntry)
        <label>{{ $t('Status', 'الحالة') }}
            <select name="status">
                @foreach(['all' => $t('All', 'الكل'), 'active' => $t('Active', 'نشط'), 'completed' => $t('Completed', 'مكتمل'), 'archived' => $t('Archived', 'مؤرشف')] as $value => $label)
                    <option value="{{ $value }}" @selected($filter('status', 'all') === $value)>{{ $label }}@if(isset($counts[$value])) ({{ $counts[$value] }})@endif</option>
                @endforeach
            </select>
        </label>
        @endunless
        <label>{{ $t('Visibility', 'الظهور') }}
            <select name="visibility">
                <option value="">{{ $t('All', 'الكل') }}</option>
                <option value="private" @selected($filter('visibility') === 'private')>{{ $t('Private', 'خاص') }}</option>
                <option value="public" @selected($filter('visibility') === 'public')>{{ $t('Public', 'عام') }}</option>
            </select>
        </label>
        @if(isset($categories) && $categories->isNotEmpty())
            <label>{{ $t('Category', 'الفئة') }}
                <select name="category_id">
                    <option value="">{{ $t('All', 'الكل') }}</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) $filter('category_id') === (string) $category->id)>{{ $ar ? $category->name_ar : $category->name_en }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @if(isset($tags) && $tags->isNotEmpty())
            <label>{{ $t('Tag', 'الوسم') }}
                <select name="tag_id">
                    <option value="">{{ $t('All', 'الكل') }}</option>
                    @foreach($tags as $tag)
                        <option value="{{ $tag->id }}" @selected((string) $filter('tag_id') === (string) $tag->id)>{{ $tag->name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <label>{{ $t('Sort', 'الترتيب') }}
            <select name="sort">
                @foreach(['recent' => $t('Newest', 'الأحدث'), 'oldest' => $t('Oldest', 'الأقدم'), 'title' => $t('Title', 'الاسم')] as $value => $label)
                    <option value="{{ $value }}" @selected($filter('sort', 'recent') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="btn-tactile-white" type="submit">{{ $t('Apply', 'تطبيق') }}</button>
    </form>
    </details>
    @if(isset($counts) && !$addEntry)
        <section class="tracker-stats" aria-label="{{ $t('Tracker summary', 'ملخص المتتبعات') }}">
            @foreach(['all' => [$t('Total Trackers', 'إجمالي المتتبعات'), 'track_changes'], 'active' => [$t('Active', 'نشط'), 'trending_up'], 'completed' => [$t('Completed', 'مكتمل'), 'check_circle'], 'archived' => [$t('Archived', 'مؤرشف'), 'archive']] as $key => [$label, $icon])
                <article class="tracker-summary-card"><span>{{ $label }} <span class="icon" aria-hidden="true">{{ $icon }}</span></span><strong>{{ $counts[$key] ?? 0 }}</strong></article>
            @endforeach
        </section>
    @endif

    @if($trackers->isEmpty())
        <section class="profile-panel today-empty">
            <span class="icon" aria-hidden="true">track_changes</span>
            <h2>{{ $t('No trackers found', 'لا توجد متتبعات') }}</h2>
        </section>
    @else
        <div class="tracker-grid">
            @foreach($trackers as $tracker)
                <x-user.tracker-card :tracker="$tracker" :add-entry="$addEntry" />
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
