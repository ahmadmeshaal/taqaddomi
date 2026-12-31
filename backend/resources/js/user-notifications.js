const trigger = document.querySelector('[data-notification-count-url]');

if (trigger) {
    const ar = document.documentElement.lang === 'ar';
    const number = new Intl.NumberFormat(document.documentElement.lang);
    const label = trigger.getAttribute('aria-label');
    const badge = trigger.querySelector('[data-notification-badge]');
    const toast = document.querySelector('[data-notification-toast]');
    const pending = new Set();
    const seen = new Set();
    let toastTimer;
    let timer;
    let refreshing = false;
    let refreshRequested = false;

    async function get(url, accept) {
        const response = await fetch(url, {
            headers: { Accept: accept }, mode: 'same-origin', redirect: 'error', cache: 'no-store',
        });
        if (!response.ok) throw new Error('Notification refresh failed');
        return response;
    }

    function paintBadge(count) {
        badge.hidden = count < 1;
        badge.textContent = count > 99 ? `${number.format(99)}+` : number.format(count);
        const countLabel = ar ? `${number.format(count)} غير مقروءة` : `${number.format(count)} unread`;
        trigger.setAttribute('aria-label', count > 0 ? `${label} (${countLabel})` : label);
    }

    async function refresh() {
        refreshRequested = true;
        if (refreshing) return;
        refreshing = true;
        try {
            while (refreshRequested) {
                refreshRequested = false;
                const ids = new Set(pending);
                pending.clear();
                const inbox = document.querySelector('[data-notification-inbox]');
                const inboxRequest = inbox
                    ? get(trigger.href, 'text/html').then(response => response.text())
                    : Promise.resolve(null);
                const eventsRequest = !inbox && ids.size
                    ? get(trigger.dataset.notificationIndexUrl + '?per_page=50', 'application/json').then(response => response.json())
                    : Promise.resolve(null);
                const [countResponse, markup, events] = await Promise.all([
                    get(trigger.dataset.notificationCountUrl, 'application/json'), inboxRequest, eventsRequest,
                ]);
                const { data: { unread_count: count } } = await countResponse.json();
                paintBadge(count);

                let hasNewUnread = events?.data.items.some(event => ids.has(event.id) && !event.read_at);
                if (markup) {
                    const page = new DOMParser().parseFromString(markup, 'text/html');
                    const updated = page.querySelector('[data-notification-inbox]');
                    if (!updated) throw new Error('Notification inbox unavailable');
                    hasNewUnread = Array.from(updated.querySelectorAll('.is-unread[data-feed-post]'))
                        .some(row => ids.has(row.dataset.feedPost));
                    const restoreFocus = inbox.contains(document.activeElement);
                    inbox.replaceWith(updated);
                    if (restoreFocus) updated.querySelector('h1').focus();
                }
                if (hasNewUnread) {
                    toast.hidden = false;
                    clearTimeout(toastTimer);
                    toastTimer = setTimeout(() => { if (!toast.matches(':focus-within')) toast.hidden = true; }, 6000);
                }
            }
        } finally {
            refreshing = false;
        }
    }

    function scheduleRefresh() {
        clearTimeout(timer);
        timer = setTimeout(() => refresh().catch(() => {}), 180);
    }

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-notification-action]')) return;
        event.preventDefault();
        const button = event.submitter ?? form.querySelector('button');
        if (button.disabled) return;
        const feedback = form.closest('[data-notification-inbox]').querySelector('[data-notification-feedback]');
        button.disabled = true;
        feedback.hidden = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, mode: 'same-origin',
            });
            if (!response.ok) throw new Error('Notification update failed');
            await refresh();
        } catch {
            feedback.hidden = false;
        } finally {
            button.disabled = false;
        }
    });

    get(trigger.dataset.notificationCountUrl, 'application/json')
        .then(response => response.json())
        .then(({ data }) => { if (!refreshing) paintBadge(data.unread_count); })
        .catch(() => {});
    if (trigger.dataset.reverbKey) {
        import('pusher-js').then(({ default: Pusher }) => {
            const port = Number(trigger.dataset.reverbPort);
            const socket = new Pusher(trigger.dataset.reverbKey, {
                cluster: 'mt1',
                wsHost: trigger.dataset.reverbHost || location.hostname,
                wsPort: port,
                wssPort: port,
                forceTLS: location.protocol === 'https:' || trigger.dataset.reverbScheme === 'https',
                enabledTransports: ['ws', 'wss'],
                disableStats: true,
                channelAuthorization: {
                    endpoint: trigger.dataset.notificationAuthUrl,
                    headers: { 'X-CSRF-TOKEN': trigger.dataset.notificationCsrf, Accept: 'application/json' },
                },
            });
            const channel = socket.subscribe(trigger.dataset.notificationChannel);
            channel.bind('pusher:subscription_succeeded', scheduleRefresh);
            channel.bind('notifications.changed', ({ id }) => {
                if (id && seen.has(id)) return;
                if (id) {
                    seen.add(id);
                    if (seen.size > 200) seen.delete(seen.values().next().value);
                    pending.add(id);
                }
                scheduleRefresh();
            });
            window.addEventListener('pagehide', () => socket.disconnect());
            window.addEventListener('pageshow', event => { if (event.persisted) socket.connect(); });
        }).catch(() => {});
    }
}
