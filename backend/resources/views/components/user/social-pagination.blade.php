@props(['pages'])
@if($pages->hasPages())
    <nav class="tracker-pager" aria-label="{{ app()->isLocale('ar') ? 'صفحات النتائج' : 'Result pages' }}">
        @if($pages->previousPageUrl())
            <a class="btn-tactile-white" rel="prev" href="{{ $pages->previousPageUrl() }}">{{ app()->isLocale('ar') ? 'السابق' : 'Previous' }}</a>
        @endif
        <span dir="ltr">{{ $pages->currentPage() }} / {{ $pages->lastPage() }}</span>
        @if($pages->nextPageUrl())
            <a class="btn-tactile-white" rel="next" href="{{ $pages->nextPageUrl() }}">{{ app()->isLocale('ar') ? 'التالي' : 'Next' }}</a>
        @endif
    </nav>
@endif
