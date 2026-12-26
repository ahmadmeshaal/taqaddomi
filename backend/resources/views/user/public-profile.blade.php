<x-user.layout :title="$profile['full_name']">
    <article class="user-card">
        @if($profile['cover_url'])<img src="{{ $profile['cover_url'] }}" alt="">@endif
        @if($profile['avatar_url'])<img src="{{ $profile['avatar_url'] }}" width="96" height="96" alt="">@endif
        <h1>{{ $profile['full_name'] }}</h1>
        <p dir="auto">{{ '@'.$profile['username'] }}</p>
        @foreach(['bio', 'occupation', 'country', 'city'] as $field)
            @if($profile[$field] ?? null)<p dir="auto">{{ $profile[$field] }}</p>@endif
        @endforeach
        @foreach($profile['external_links'] ?? [] as $link)<p><a href="{{ $link }}" rel="me noreferrer">{{ $link }}</a></p>@endforeach
        @foreach($profile['interests'] ?? [] as $interest)<span>{{ $interest['name_'.app()->getLocale()] }}</span>@endforeach
        @if($owner)
            @foreach(['avatar' => 'Avatar', 'cover' => 'Cover image'] as $kind => $label)
                <details><summary>{{ __($label) }}</summary>
                    <x-user.action :action="url('/api/v1/user/me/images/'.$kind)" label="Upload image" :destination="route('pages.profile')">
                        <input type="file" name="image" accept="image/png,image/jpeg,image/webp" aria-label="{{ __($label) }}" required>
                    </x-user.action>
                    @if($profile[$kind.'_url'])
                        <x-user.action :action="url('/api/v1/user/me/images/'.$kind)" method="DELETE" label="Remove image" :destination="route('pages.profile')" />
                    @endif
                </details>
            @endforeach
            <form method="post" action="{{ route('pages.profile.update') }}">
                @csrf @method('PATCH')
                <x-user.field name="full_name" label="Full name" :value="$profile['full_name']" maxlength="80" required />
                @foreach(['bio' => 'Biography', 'occupation' => 'Occupation', 'country' => 'Country', 'city' => 'City'] as $name => $label)
                    <x-user.field :name="$name" :label="$label" :value="$profile[$name]" />
                @endforeach
                <label>{{ __('Visibility') }}
                    <select name="account_visibility">
                        <option value="private">{{ __('Private') }}</option>
                        @if($profile['can_publish_profile'])
                            <option value="public" @selected($profile['account_visibility'] === 'public')>{{ __('Public') }}</option>
                        @endif
                    </select>
                </label>
                <fieldset><legend>{{ __('Visible profile fields') }}</legend>
                    @foreach(['bio','occupation','country','city','interests','links'] as $key)
                        <input type="hidden" name="profile_preferences[show_{{ $key }}]" value="0">
                        <label><input type="checkbox" name="profile_preferences[show_{{ $key }}]" value="1" @checked($profile['profile_preferences']['show_'.$key] ?? false)> {{ __(ucfirst($key)) }}</label>
                    @endforeach
                </fieldset>
                <button class="primary">{{ __('Save changes') }}</button>
            </form>
        @endif
    </article>
</x-user.layout>
