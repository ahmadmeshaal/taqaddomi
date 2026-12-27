document.querySelectorAll('[data-hero-tab]').forEach(button => {
    button.addEventListener('click', () => {
        const daily = button.dataset.heroTab === 'daily';
        document.getElementById('content-daily').classList.toggle('hidden', ! daily);
        document.getElementById('content-journey').classList.toggle('hidden', daily);
        for (const tab of document.querySelectorAll('[data-hero-tab]')) {
            tab.setAttribute('aria-selected', String(tab === button));
        }
    });
});

document.querySelectorAll('#faq .tactile-card-lg').forEach((card, index) => {
    const row = card.querySelector('.flex.items-center.justify-between.mb-2');
    const heading = row?.querySelector('h3');
    const arrow = row?.querySelector('.w-8.h-8');
    const answer = card.querySelector('p');
    if (! row || ! heading || ! arrow || ! answer) return;

    const question = document.createElement('button');
    question.type = 'button';
    question.className = `faq-question ${heading.className}`;
    question.setAttribute('aria-expanded', 'false');
    answer.id = `faq-answer-${index + 1}`;
    question.setAttribute('aria-controls', answer.id);
    question.append(heading, arrow);
    arrow.classList.add('faq-arrow');
    answer.classList.add('faq-answer');
    answer.hidden = true;
    row.replaceChildren(question);
    question.addEventListener('click', () => {
        const open = question.getAttribute('aria-expanded') === 'true';
        question.setAttribute('aria-expanded', String(! open));
        answer.hidden = open;
    });
});
