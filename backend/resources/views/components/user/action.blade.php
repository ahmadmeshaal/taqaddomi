@props(['action', 'method' => 'POST', 'destination' => null, 'label', 'google' => false])
<form method="post" enctype="multipart/form-data" action="{{ $action }}" data-user-action data-next="{{ $destination }}" @if($google) data-google @endif>
    @csrf
    @if($method !== 'POST') @method($method) @endif
    {{ $slot }}
    <button type="submit" class="primary">{{ __($label) }}</button>
    <p role="status" aria-live="polite"></p>
</form>
