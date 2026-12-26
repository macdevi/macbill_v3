(() => {
    const modal = document.getElementById('pkg-offer-modal');
    const open = document.getElementById('pkg-offer-open');

    if (!modal || !open) {
        return;
    }

    const select = document.getElementById('pkg-offer-router');
    const groups = modal.querySelectorAll('.pkg-offer-group');

    const showGroup = () => {
        groups.forEach((group) => {
            group.hidden = !select || group.dataset.router !== select.value;
        });
    };

    if (select) {
        select.addEventListener('change', showGroup);
    }

    open.addEventListener('click', () => {
        showGroup();
        modal.showModal();
    });
    modal.querySelectorAll('[data-offer-close]').forEach((button) => {
        button.addEventListener('click', () => modal.close());
    });
})();
