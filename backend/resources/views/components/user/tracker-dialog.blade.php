@props(['id', 'title', 'description', 'action', 'method' => 'POST', 'submit'])
@php($ar = app()->isLocale('ar'))
<dialog id="{{ $id }}" class="tracker-dialog" aria-labelledby="{{ $id }}-title">
    <form class="tracker-form" method="post" action="{{ $action }}">
        @csrf
        @if($method !== 'POST') @method($method) @endif
        <section class="tracker-form-card">
            <header class="tracker-form-heading">
                <div class="tracker-form-title-row">
                    @if($id !== 'edit-tracker')<span class="tracker-form-rocket icon" aria-hidden="true">rocket_launch</span>@endif
                    <div>@if($id === 'edit-tracker')<span class="tracker-dialog-eyebrow">{{ $ar ? 'إعدادات المتتبع' : 'TRACKER SETTINGS' }}</span>@endif<h2 id="{{ $id }}-title">{{ $title }}</h2>@if($id !== 'edit-tracker')<p>{{ $description }}</p>@endif</div>
                </div>
                <button class="dialog-close" type="button" aria-label="{{ $ar ? 'إغلاق' : 'Close' }}" onclick="this.closest('dialog').close()">&times;</button>
            </header>
            {{ $slot }}
            <footer class="tracker-form-actions">
                <button class="btn-tactile-white" type="button" onclick="this.closest('dialog').close()">{{ $ar ? 'إلغاء' : 'Cancel' }}</button>
                <button class="btn-tactile-green" type="submit">{{ $submit }} <span class="icon" aria-hidden="true">{{ $id === 'edit-tracker' ? 'check' : 'rocket_launch' }}</span></button>
            </footer>
        </section>
    </form>
</dialog>
