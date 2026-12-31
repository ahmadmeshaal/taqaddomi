import Alpine from 'alpinejs';
import './user-actions';
import './user-recovery';
import './user-following-feed';

const root = document.documentElement;
const systemDark = matchMedia('(prefers-color-scheme: dark)');
function syncTheme() {
    root.classList.toggle('dark', root.dataset.theme === 'dark' || (root.dataset.theme === 'system' && systemDark.matches));
}
syncTheme();
systemDark.addEventListener('change', syncTheme);
Alpine.start();

const notifications = document.querySelector('[data-notification-count-url]');
if (notifications) {
    fetch(notifications.dataset.notificationCountUrl, { headers: { Accept: 'application/json' }, mode: 'same-origin', cache: 'no-store' })
        .then(response => response.ok ? response.json() : null)
        .then(result => {
            const count = result?.data?.unread_count;
            if (!Number.isInteger(count) || count < 1) return;
            const badge = notifications.querySelector('[data-notification-badge]');
            const number = new Intl.NumberFormat(root.lang);
            badge.textContent = count > 99 ? `${number.format(99)}+` : number.format(count);
            badge.hidden = false;
            const countLabel = root.lang === 'ar' ? `${number.format(count)} غير مقروءة` : `${number.format(count)} unread`;
            notifications.setAttribute('aria-label', `${notifications.getAttribute('aria-label')} (${countLabel})`);
        })
        .catch(() => {});
}

// An unchanged link is omitted, just like the original entry editor. An
// explicit empty value still reaches Laravel when the owner clears the link.
document.querySelectorAll('input[data-original-entry-link]').forEach(input => {
    input.form?.addEventListener('formdata', event => {
        if (input.value === input.dataset.originalEntryLink) event.formData.delete('link');
    });
});

// The long-lived cookie is restricted to the user API path, including for older devices.
if (document.querySelector('[data-resume-session]')) {
    fetch('/api/v1/user/auth/me', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' })
        .then(response => { if (response.ok) location.replace('/app'); })
        .catch(() => {});
}
