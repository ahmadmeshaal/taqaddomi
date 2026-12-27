@props(['name', 'label', 'type' => 'text', 'value' => null, 'icon' => null])
<div class="field" x-data="{ visible: false }">
    <label for="user-{{ $name }}">{{ __($label) }}</label>
    <div class="field-control">
        @if($icon)<span class="auth-field-icon material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>@endif
        <input id="user-{{ $name }}" name="{{ $name }}" type="{{ $type }}" {{ $attributes }}
               @if($type === 'password') :type="visible ? 'text' : 'password'" @else value="{{ old($name, $value) }}" @endif
               @error($name) aria-invalid="true" aria-describedby="error-{{ $name }}" @enderror>
        @if($type === 'password')
            <button type="button" class="field-toggle" @click="visible = !visible" :aria-pressed="visible.toString()" aria-label="{{ __('Show password') }}" title="{{ __('Show password') }}"><span class="material-symbols-outlined text-[20px]" aria-hidden="true" x-text="visible ? 'visibility_off' : 'visibility'">visibility</span></button>
        @endif
    </div>
    @error($name)<p id="error-{{ $name }}" role="alert">{{ $message }}</p>@enderror
</div>
