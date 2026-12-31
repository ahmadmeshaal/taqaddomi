@php
    $ar = app()->isLocale('ar');
    $dashboard = route('pages.dashboard');
    $checked = array_map('intval', $selected);
@endphp
<x-user.app :title="$ar ? 'اختر اهتماماتك' : 'Choose your interests'" current="">
<section class="profile-panel settings-stack onboarding-page" x-data="{ count: {{ count($checked) }} }">
    <header>
        <span class="profile-eyebrow">{{ $ar ? 'البداية' : 'GETTING STARTED' }}</span>
        <h1>{{ $ar ? 'اختر اهتماماتك' : 'Choose your interests' }}</h1>
        <p class="text-sm text-stone-600">{{ $ar ? 'خطوة اختيارية. اختر حتى 10 فئات أو تخطَّ الآن. لن تُنشر اهتماماتك تلقائياً.' : 'This step is optional. Choose up to 10 categories or skip for now. Interests are never published automatically.' }}</p>
    </header>

    <form method="post" data-user-action class="settings-stack"
          action="{{ $terminal ? url('/api/v1/user/me/interests') : url('/api/v1/user/me/onboarding') }}"
          >
        @csrf
        @if($terminal)
            <input type="hidden" name="_method" value="PATCH">
        @else
            <input type="hidden" name="current_step" value="1">
        @endif

        @forelse($categories as $category)
            <label class="checkbox-row">
                <input type="checkbox" name="interests[]" value="{{ $category->id }}" @checked(in_array($category->id, $checked))
                       @change="count += $el.checked ? 1 : -1" :disabled="!$el.checked && count >= 10">
                {{ $ar ? $category->name_ar : $category->name_en }}
            </label>
        @empty
            <p class="text-sm text-stone-600">{{ $ar ? 'لا توجد فئات متاحة حالياً.' : 'No categories are available right now.' }}</p>
        @endforelse

        <div class="flex flex-wrap gap-2">
            @if($terminal)
                <button class="btn-tactile-green" type="submit" data-next="{{ $dashboard }}">{{ $ar ? 'حفظ ومتابعة' : 'Save and continue' }}</button>
            @else
                <button class="btn-tactile-green" type="submit" name="action" value="complete" data-next="{{ $dashboard }}">{{ $ar ? 'حفظ ومتابعة' : 'Save and continue' }}</button>
                <button class="btn-tactile-white" type="submit" name="action" value="save" data-done="{{ $ar ? 'حُفظ التقدم.' : 'Progress saved.' }}">{{ $ar ? 'حفظ للمتابعة لاحقاً' : 'Save for later' }}</button>
                <button class="btn-tactile-white" type="submit" name="action" value="skip" data-next="{{ $dashboard }}">{{ $ar ? 'تخطي الآن' : 'Skip for now' }}</button>
            @endif
        </div>
        <p role="status" aria-live="polite" class="user-form-error"></p>
    </form>
</section>
</x-user.app>
