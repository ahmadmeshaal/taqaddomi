document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-user-action]')) return;
    event.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;
    const ar = document.documentElement.lang === 'ar';
    const status = form.querySelector('[role=status]');
    const button = form.querySelector('button[type=submit]');
    form.setAttribute('aria-busy', 'true');
    button.disabled = true;
    status.textContent = ar ? 'جارٍ الحفظ…' : 'Saving…';
    status.dataset.feedback = 'pending';
    try {
        const response = await fetch(form.getAttribute('action'), {
            method: 'POST', body: new FormData(form, event.submitter || undefined), credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        const result = await response.json();
        if (!response.ok) {
            status.dataset.feedback = 'error';
            const messages = Object.values(result.errors || {}).flat();
            status.textContent = messages.join(' ') || result.message || (ar ? 'تعذّر الحفظ.' : 'Could not save.');
            return;
        }
        if (form.hasAttribute('data-google')) {
            const provider = new URL(result.data.url);
            if (provider.origin !== 'https://accounts.google.com') throw new Error();
            location.assign(provider.href);
        } else if (result.data?.signed_out) {
            location.assign('/login');
        } else if (event.submitter?.dataset.next || form.dataset.next) {
            const next = new URL(event.submitter?.dataset.next || form.dataset.next, location.origin);
            if (next.origin !== location.origin) throw new Error();
            location.assign(next.href);
        } else {
            status.dataset.feedback = 'success';
            status.textContent = event.submitter?.dataset.done || (ar ? 'تم إرسال الطلب.' : 'Request submitted.');
        }
    } catch {
        status.dataset.feedback = 'error';
        status.textContent = ar ? 'تعذّر إكمال الطلب. حاول مجدداً.' : 'The request could not be completed. Try again.';
    } finally {
        form.removeAttribute('aria-busy');
        button.disabled = false;
    }
});
