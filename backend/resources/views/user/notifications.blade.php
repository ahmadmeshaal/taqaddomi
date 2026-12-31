@php
    use App\Services\Account\UserNotifications as Notice;
    $ar = app()->isLocale('ar');
    $t = fn ($en, $arabic) => $ar ? $arabic : $en;
    $title = $t('Notifications', 'الإشعارات');
    $next = $page->nextPageUrl();
@endphp
<x-user.app :title="$title" current="notifications">
    <section class="notification-inbox" data-cursor-list data-notification-inbox aria-labelledby="notifications-heading">
        <header class="profile-page-heading">
            <h1 id="notifications-heading" tabindex="-1">{{ $title }}</h1>
            @if($unread)
                <form method="post" action="{{ route('pages.notifications.read-all') }}" data-notification-action>
                    @csrf @method('PATCH')
                    <button class="btn-tactile-white" type="submit">{{ $t('Mark all as read', 'تحديد الكل كمقروء') }}</button>
                </form>
            @endif
        </header>
        <p role="alert" data-notification-feedback hidden>{{ $t('Could not update notifications. Try again.', 'تعذّر تحديث الإشعارات. حاول مرة أخرى.') }}</p>
        <div class="notification-list" data-feed-posts aria-busy="false">
            @foreach($page as $notification)
                @php
                    $data = $notification->data;
                    $actor = $actors->get($data['actor_id'] ?? null);
                    $publicActor = $actor && $publicActors->has($actor->id);
                    $name = $publicActor ? $actor->full_name : ($actor ? '@'.$actor->username : null);
                    $avatar = $publicActor && $actor->avatar_media_id
                        ? url('/api/v1/user/profiles/'.$actor->username.'/images/avatar').'?v='.$actor->avatar_media_id
                        : null;
                    [$icon, $label, $destination] = match ($notification->type) {
                        Notice::FOLLOW => ['person_add', $t('followed you.', 'بدأ بمتابعتك.'), route('pages.relationships', ['section' => 'followers'])],
                        Notice::REQUEST => ['person_add', $t('requested to follow you.', 'طلب متابعتك.'), route('pages.relationships', ['section' => 'incoming'])],
                        Notice::APPROVAL => ['how_to_reg', $t('accepted your follow request.', 'وافق على طلب متابعتك.'), route('pages.relationships', ['section' => 'following'])],
                        Notice::TRACKER_FOLLOW => ['track_changes', $t('followed your tracker.', 'بدأ بمتابعة متتبّعك.'), route('pages.tracker', $data['tracker_id'])],
                        Notice::REACTION => ['favorite', $t('reacted to your post.', 'تفاعل مع منشورك.'), route('pages.posts.show', $data['post_id'])],
                        Notice::COMMENT => ['chat_bubble', $t('commented on your post.', 'علّق على منشورك.'), route('pages.posts.show', $data['post_id']).'#comments'],
                        Notice::REPLY => ['reply', $t('replied to your comment.', 'ردّ على تعليقك.'), route('pages.posts.show', $data['post_id']).'#comments'],
                        Notice::REMINDER => ['schedule', $t('It’s time to check your tracker.', 'حان وقت متابعة متتبّعك.'), route('pages.tracker', $data['tracker_id'])],
                    };
                    $date = $notification->created_at->copy()->setTimezone(auth('web')->user()->settings?->timezone ?? config('app.timezone'));
                @endphp
                <article @class(['notification-row', 'is-unread' => ! $notification->read_at]) data-feed-post="{{ $notification->id }}" tabindex="-1">
                    <span class="notification-avatar" aria-hidden="true">
                        @if($avatar)
                            <img src="{{ $avatar }}" alt="" loading="lazy">
                        @elseif($actor)
                            {{ mb_strtoupper(mb_substr($actor->username, 0, 1)) }}
                        @else
                            <span class="icon">{{ $icon }}</span>
                        @endif
                    </span>
                    <div class="notification-copy">
                        <a href="{{ $destination }}">
                            @if($name)<strong><bdi>{{ $name }}</bdi></strong>@endif
                            {{ $label }}
                        </a>
                        <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $date->translatedFormat($t('j M Y, H:i', 'j M Y، H:i')) }}</time>
                    </div>
                    @unless($notification->read_at)
                        <form method="post" action="{{ route('pages.notifications.read', $notification->id) }}" data-notification-action>
                            @csrf @method('PATCH')
                            <button class="top-button icon-button notification-read" type="submit"
                                aria-label="{{ $t('Mark notification as read', 'تحديد الإشعار كمقروء') }}"
                                title="{{ $t('Mark as read', 'تحديد كمقروء') }}"><span class="icon" aria-hidden="true">done</span></button>
                        </form>
                    @endunless
                </article>
            @endforeach
        </div>
        @if($page->isEmpty())
            <div class="following-empty">
                <span class="icon" aria-hidden="true">notifications_none</span>
                <h2>{{ $t('No notifications yet', 'لا توجد إشعارات بعد') }}</h2>
                <p>{{ $t('Updates and tracker reminders will appear here.', 'ستظهر تحديثاتك وتذكيرات المتتبّعات هنا.') }}</p>
            </div>
        @endif
        <div class="following-pagination">
            <p role="status" data-feed-status tabindex="-1"
                data-loading="{{ $t('Loading notifications…', 'جارٍ تحميل الإشعارات…') }}"
                data-complete="{{ $t('No more notifications.', 'لا توجد إشعارات أخرى.') }}"></p>
            <p role="alert" data-feed-error hidden>{{ $t('Could not load more notifications. Try again.', 'تعذّر تحميل المزيد من الإشعارات. حاول مرة أخرى.') }}</p>
            @if($next)
                <a class="btn-tactile-white" data-feed-more href="{{ $next }}">{{ $t('Load more', 'تحميل المزيد') }}</a>
            @endif
        </div>
    </section>
</x-user.app>
