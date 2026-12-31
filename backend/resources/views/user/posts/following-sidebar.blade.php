<aside class="following-sidebar" aria-label="{{ $t('Community information', 'معلومات المجتمع') }}">
    <section class="following-side-card following-prompt">
        <span class="icon" aria-hidden="true">lightbulb</span>
        <span class="following-eyebrow">{{ $t('A LITTLE REMINDER', 'تذكير صغير') }}</span>
        <h2>{{ $t('Progress is better when it’s shared.', 'التقدّم أجمل حين نشاركه.') }}</h2>
        <p>{{ $t('Every small step can inspire someone else to take theirs.', 'كل خطوة صغيرة قد تلهم شخصًا آخر ليخطو خطوته.') }}</p>
    </section>
    <section class="following-side-card">
        <h2><span class="icon" aria-hidden="true">volunteer_activism</span>{{ $t('Community guidelines', 'إرشادات المجتمع') }}</h2>
        <ul>
            @foreach([
                $t('Celebrate progress at every size.', 'احتفِ بالتقدّم مهما كان صغيرًا.'),
                $t('Be kind and encourage others.', 'كن لطيفًا وشجّع الآخرين.'),
                $t('Share what helps you grow.', 'شارك ما يساعدك على التطوّر.'),
            ] as $guideline)
                <li><span class="icon" aria-hidden="true">check_circle</span>{{ $guideline }}</li>
            @endforeach
        </ul>
    </section>
    <section class="following-side-card following-tip">
        <span class="icon" aria-hidden="true">tips_and_updates</span>
        <div>
            <h2>{{ $t('Share your progress', 'شارك تقدّمك') }}</h2>
            <p>{{ $t('Use the share action on an eligible progress entry.', 'استخدم خيار المشاركة في سجلّ تقدّم مؤهل.') }}</p>
        </div>
    </section>
</aside>
