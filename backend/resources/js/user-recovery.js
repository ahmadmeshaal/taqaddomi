async function prepareRecoveryForm() {
    const path = location.pathname;
    if (!['/reset-password', '/verify-email'].includes(path)) return;
    const form = document.querySelector('form[data-user-action]');
    if (!form) return;
    const link = new URLSearchParams(location.hash.slice(1));
    history.replaceState(null, '', location.pathname);
    for (const name of ['token', 'email', 'id']) {
        if (form.elements[name]) form.elements[name].value = link.get(name) || '';
    }
    const button = form.querySelector('button[type=submit]');
    button.disabled = true;
    let valid = Boolean(link.get('token'));
    if (valid && path === '/reset-password') {
        const fields = new FormData();
        for (const key of ['_token', 'email', 'token']) fields.set(key, form.elements[key].value);
        try {
            const response = await fetch('/api/v1/user/auth/reset-password/validate', {
                method: 'POST', body: fields, headers: { Accept: 'application/json' },
            });
            valid = response.ok && (await response.json()).data.valid;
        } catch { valid = false; }
    }
    button.disabled = !valid;
    if (!valid) {
        const status = form.querySelector('[role=status]');
        status.dataset.feedback = 'error';
        status.textContent = document.documentElement.lang === 'ar'
        ? 'تعذّر التحقق من الرابط. افتح أحدث رسالة أو اطلب رابطاً جديداً.'
        : 'Could not verify this link. Open the latest email or request a new link.';
    }
}

prepareRecoveryForm();
