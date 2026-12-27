@props(['target', 'state' => null, 'requestApproval' => false])
@php
    $ar = app()->isLocale('ar');
    [$action, $label] = match ($state) {
        'accepted' => ['unfollow', $ar ? 'إلغاء المتابعة' : 'Unfollow'],
        'pending' => ['cancel', $ar ? 'إلغاء طلب المتابعة' : 'Cancel follow request'],
        default => ['follow', $requestApproval ? ($ar ? 'طلب المتابعة' : 'Request to follow') : ($ar ? 'متابعة' : 'Follow')],
    };
@endphp
<div class="social-actions">
    <x-user.social-action :route="route('pages.relationships.change', ['target' => $target, 'operation' => $action])" :label="$label" :primary="$action === 'follow'" />
    <x-user.social-action :route="route('pages.relationships.change', ['target' => $target, 'operation' => 'block'])" :label="$ar ? 'حظر' : 'Block'" />
</div>
