document.addEventListener('click', async (event) => {
    const more = event.target instanceof Element ? event.target.closest('[data-feed-more]') : null;
    const feed = more?.closest('[data-cursor-list]');
    if (!feed) return;
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

    event.preventDefault();
    if (more.getAttribute('aria-disabled') === 'true') return;

    const posts = feed.querySelector('[data-feed-posts]');
    const status = feed.querySelector('[data-feed-status]');
    const error = feed.querySelector('[data-feed-error]');
    more.setAttribute('aria-disabled', 'true');
    posts.setAttribute('aria-busy', 'true');
    status.textContent = status.dataset.loading;
    error.hidden = true;

    try {
        const response = await fetch(more.href, { mode: 'same-origin', redirect: 'error', cache: 'no-store' });
        if (!response.ok) throw new Error('Feed request failed');

        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const nextPosts = page.querySelector('[data-feed-posts]');
        if (!nextPosts) throw new Error('Feed page unavailable');
        if (!feed.isConnected) return;

        const seen = new Set(Array.from(posts.children, post => post.dataset.feedPost));
        const added = Array.from(nextPosts.children).filter(post => !seen.has(post.dataset.feedPost));
        const next = page.querySelector('[data-feed-more]');
        posts.append(...added);
        if (next) {
            more.href = next.href;
        } else {
            more.hidden = true;
        }
        status.textContent = next ? '' : status.dataset.complete;
        if (added.length) {
            added[0].focus();
        } else if (!next) {
            status.focus();
        }
    } catch {
        status.textContent = '';
        error.hidden = false;
    } finally {
        posts.setAttribute('aria-busy', 'false');
        more.removeAttribute('aria-disabled');
    }
});
