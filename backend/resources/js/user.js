import Alpine from 'alpinejs';
import './user-actions';
import './user-recovery';

const root = document.documentElement;
const systemDark = matchMedia('(prefers-color-scheme: dark)');
function syncTheme() {
    root.classList.toggle('dark', root.dataset.theme === 'dark' || (root.dataset.theme === 'system' && systemDark.matches));
}
syncTheme();
systemDark.addEventListener('change', syncTheme);
Alpine.start();

// The long-lived cookie is restricted to the user API path, including for older devices.
if (document.querySelector('[data-resume-session]')) {
    fetch('/api/v1/user/auth/me', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' })
        .then(response => { if (response.ok) location.replace('/app'); })
        .catch(() => {});
}
