@php
    $t = fn (string $en, string $ar) => app()->isLocale('ar') ? $ar : $en;
    $title = $t('Community feed', 'موجز المجتمع');
    $tab = $explore ? 'explore' : 'following';
    $searchParams = $search === '' ? [] : ['q' => $search];
    $feedUrl = route('pages.community-feed', ['feed' => $tab] + $searchParams);
@endphp
<x-user.app :title="$title" current="community-feed">
    <div class="following-feed" data-following-feed>
        <header class="following-welcome">
            <div>
                <span class="following-eyebrow"><span class="icon" aria-hidden="true">diversity_3</span> {{ $t('TAQADDOMI COMMUNITY', 'مجتمع تقدّمي') }}</span>
                <h1>{{ $t('Grow better,', 'ننمو بشكل أفضل') }} <span>{{ $t('together.', 'معًا.') }}</span></h1>
                <p>{{ $t('Find inspiration in small wins, share your progress, and keep each other moving forward.', 'استلهم من الإنجازات الصغيرة، وشارك تقدّمك، وشجّع الآخرين على المواصلة.') }}</p>
            </div>
            <div class="following-illustration" aria-hidden="true"><span class="icon">psychiatry</span><i>✦</i><b>✧</b></div>
        </header>
        <div class="following-layout">
            <section class="following-column" aria-labelledby="following-title">
                <header class="following-heading">
                    <div>
                        <span class="following-eyebrow">{{ $t('YOUR DAILY DOSE OF MOTIVATION', 'جرعتك اليومية من التحفيز') }}</span>
                        <h2 id="following-title">{{ $title }}</h2>
                    </div>
                    <form class="following-search" method="get" action="{{ route('pages.community-feed') }}" role="search" aria-label="{{ $t('Search the community feed', 'البحث في موجز المجتمع') }}">
                        <input type="hidden" name="feed" value="{{ $tab }}">
                        <button type="submit" aria-label="{{ $t('Search', 'بحث') }}"><span class="icon" aria-hidden="true">search</span></button>
                        <input type="search" name="q" value="{{ $search }}" maxlength="{{ $searchLimit }}" dir="auto"
                            placeholder="{{ $t('Search the feed', 'ابحث في الموجز') }}" aria-label="{{ $t('Search posts or authors', 'البحث عن منشورات أو كُتّاب') }}">
                    </form>
                </header>
                <div class="following-toolbar">
                    <nav class="following-filters" aria-label="{{ $title }}">
                        <a href="{{ route('pages.community-feed', ['feed' => 'explore'] + $searchParams) }}" @if($explore) aria-current="page" @endif>{{ $t('Explore', 'استكشاف') }}</a>
                        <a href="{{ route('pages.community-feed', ['feed' => 'following'] + $searchParams) }}" @unless($explore) aria-current="page" @endunless>{{ $t('Following', 'المتابَعون') }}</a>
                    </nav>
                    <a class="btn-tactile-white following-saved" href="{{ route('pages.posts.saved') }}"><span class="icon" aria-hidden="true">bookmark</span>{{ $t('Saved Posts', 'المنشورات المحفوظة') }}</a>
                </div>
                @if($status !== 200)
                    <section class="following-empty">
                        <h3 role="alert">{{ match ($status) {
                            400 => $t('This feed page is no longer available.', 'صفحة الموجز هذه غير متاحة.'),
                            422 => $t("Enter a search term of up to {$searchLimit} characters.", "أدخل عبارة بحث لا تتجاوز {$searchLimit} حرفًا."),
                            default => $t('Could not load the feed.', 'تعذّر تحميل الموجز.'),
                        } }}</h3>
                        <a class="btn-tactile-white" href="{{ $feedUrl }}">{{ $t('Reload feed', 'إعادة تحميل الموجز') }}</a>
                    </section>
                @elseif($posts->isEmpty())
                    <section class="following-empty">
                        <span class="icon" aria-hidden="true">forum</span>
                        @if($search !== '')
                            <h3>{{ $t('No posts match your search', 'لا توجد منشورات تطابق بحثك') }}</h3>
                            <p>{{ $t('Try a different word or author name.', 'جرّب كلمة أخرى أو اسم كاتب آخر.') }}</p>
                            <a class="btn-tactile-white" href="{{ route('pages.community-feed', ['feed' => $tab]) }}">{{ $t('Clear search', 'مسح البحث') }}</a>
                        @elseif($explore)
                            <h3>{{ $t('The community is warming up', 'المجتمع يستعدّ للانطلاق') }}</h3>
                            <p>{{ $t('Public posts shared with the community will appear here.', 'ستظهر هنا المنشورات العامة التي يشاركها أعضاء المجتمع.') }}</p>
                            <a class="btn-tactile-green" href="{{ route('pages.trackers') }}">{{ $t('Go to My Trackers', 'انتقل إلى متتبّعاتي') }} <span class="icon" aria-hidden="true">{{ $t('arrow_forward', 'arrow_back') }}</span></a>
                        @else
                            <h3>{{ $t('No followed posts yet', 'لا توجد منشورات من المتابَعين بعد') }}</h3>
                            <p>{{ $t('Updates shared by people and trackers you follow will appear here.', 'ستظهر هنا تحديثات الأشخاص والمتتبّعات التي تتابعها.') }}</p>
                            <a class="btn-tactile-green" href="{{ route('pages.relationships', ['section' => 'following']) }}">{{ $t('Find people', 'ابحث عن أشخاص') }} <span class="icon" aria-hidden="true">{{ $t('arrow_forward', 'arrow_back') }}</span></a>
                        @endif
                    </section>
                @endif
                @if($status === 200)
                    <div class="following-posts" data-feed-posts aria-busy="false">
                        @foreach($posts as $post)
                            <x-user.post-card :post="$post" reportable tabindex="-1" :data-feed-post="$post['id']" />
                        @endforeach
                    </div>
                    <div class="following-pagination">
                        <p role="status" data-feed-status tabindex="-1"
                            data-loading="{{ $t('Loading more posts…', 'جارٍ تحميل المزيد من المنشورات…') }}"
                            data-complete="{{ $t('No more posts.', 'لا توجد منشورات أخرى.') }}"></p>
                        <p role="alert" data-feed-error hidden>
                            {{ $t('Could not load more posts. Try again or', 'تعذّر تحميل المزيد من المنشورات. حاول مرة أخرى أو') }}
                            <a href="{{ $feedUrl }}">{{ $t('reload the feed.', 'أعِد تحميل الموجز.') }}</a>
                        </p>
                        @if($nextPage)
                            <a class="btn-tactile-white" href="{{ $nextPage }}" data-feed-more>{{ $t('Load more', 'تحميل المزيد') }}</a>
                        @endif
                    </div>
                @endif
            </section>
            @include('user.posts.following-sidebar')
        </div>
    </div>
</x-user.app>
