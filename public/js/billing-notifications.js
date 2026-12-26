(() => {
    const root = document.getElementById('billing-notif');

    if (!root) {
        return;
    }

    const button = document.getElementById('billing-notif-button');
    const panel = document.getElementById('billing-notif-panel');
    const badge = document.getElementById('billing-notif-badge');
    const list = document.getElementById('billing-notif-list');
    const empty = document.getElementById('billing-notif-empty');
    const close = document.getElementById('billing-notif-close');
    let loading = false;

    const render = (data) => {
        const count = Number(data.count) || 0;
        const items = Array.isArray(data.items) ? data.items : [];

        badge.hidden = count === 0;
        badge.textContent = count > 99 ? '99+' : String(count);
        button.setAttribute('aria-label', count > 0 ? `Notifikasi, ${count} menunggu` : 'Notifikasi');
        list.replaceChildren();

        items.forEach((item) => {
            const row = document.createElement('li');
            const title = document.createElement('strong');
            const detail = document.createElement('span');
            const time = document.createElement('small');

            title.textContent = item.title;
            detail.textContent = item.detail;
            time.textContent = item.time;
            const link = document.createElement('a');

            link.href = item.url;
            link.append(title, detail, time);
            row.append(link);
            list.append(row);
        });

        empty.hidden = items.length > 0;
    };

    const load = async () => {
        if (loading) {
            return;
        }

        loading = true;

        try {
            const response = await fetch(root.dataset.url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (response.ok) {
                render(await response.json());
            }
        } catch (error) {
            // Koneksi terputus: badge tetap seperti sebelumnya.
        } finally {
            loading = false;
        }
    };

    const setOpen = (open) => {
        if (open) {
            panel.style.top = `${Math.round(button.getBoundingClientRect().bottom + 8)}px`;
            load();
        }

        panel.hidden = !open;
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    button.addEventListener('click', () => setOpen(panel.hidden));
    close.addEventListener('click', () => setOpen(false));
    document.addEventListener('click', (event) => {
        if (!panel.hidden && !root.contains(event.target)) {
            setOpen(false);
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            setOpen(false);
        }
    });

    load();
    setInterval(() => {
        if (document.visibilityState === 'visible') {
            load();
        }
    }, 60000);
})();
