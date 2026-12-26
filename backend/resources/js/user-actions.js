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
        const fields = new FormData(form, event.submitter || undefined);
        const headers = { Accept: 'application/json' };
        let method = 'POST';
        let body = fields;
        if (fields.has('external_links_text')) {
            const links = String(fields.get('external_links_text'));
            const profile = Object.fromEntries(fields);
            delete profile._token;
            delete profile._method;
            delete profile.external_links_text;
            profile.external_links = links.split(/\r?\n/).map(link => link.trim()).filter(Boolean);
            method = 'PATCH';
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-TOKEN'] = String(fields.get('_token'));
            body = JSON.stringify(profile);
        }
        const response = await fetch(form.getAttribute('action'), {
            method, body, credentials: 'same-origin', headers,
        });
        if (response.ok && form.hasAttribute('data-user-download')) {
            const file = await response.blob();
            const url = URL.createObjectURL(file);
            const link = document.createElement('a');
            link.href = url;
            link.download = 'taqaddomi-personal-data.zip';
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
            status.dataset.feedback = 'success';
            status.textContent = ar ? 'تم تنزيل الملف.' : 'Download started.';
            return;
        }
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
