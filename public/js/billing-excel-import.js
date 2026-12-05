(() => {
    const picks = [...document.querySelectorAll('.ei-pick:not(:disabled)')];
    const all = document.getElementById('ei-all');
    const allPages = document.getElementById('ei-all-pages');
    const save = document.getElementById('ei-save');
    const counter = document.getElementById('ei-count');

    function sync() {
        const count = picks.filter(pick => pick.checked).length;
        const total = allPages && allPages.checked
            ? Number(allPages.dataset.total || 0) : count;
        if (counter) counter.textContent = String(total);
        if (save) save.disabled = total === 0;
        if (all) {
            all.disabled = picks.length === 0;
            all.checked = picks.length > 0 && count === picks.length;
            all.indeterminate = count > 0 && count < picks.length;
        }
    }

    all?.addEventListener('change', () => {
        picks.forEach(pick => pick.checked = all.checked);
        if (!all.checked && allPages) allPages.checked = false;
        sync();
    });

    allPages?.addEventListener('change', () => {
        if (allPages.checked) picks.forEach(pick => pick.checked = true);
        sync();
    });

    picks.forEach(pick => pick.addEventListener('change', () => {
        if (!pick.checked && allPages) allPages.checked = false;
        sync();
    }));
    sync();

    document.querySelectorAll('.ei-submit').forEach(form => {
        form.addEventListener('submit', () => {
            const button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
                button.textContent = 'Memproses...';
            }
        });
    });
})();
