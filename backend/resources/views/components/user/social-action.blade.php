@props(['route', 'label', 'primary' => false])
<form method="post" action="{{ $route }}" class="social-action">
    @csrf
    <button type="submit" @class(['btn-tactile-green' => $primary, 'btn-tactile-white' => ! $primary])>{{ $label }}</button>
</form>
