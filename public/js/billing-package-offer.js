(() => {
    const modal = document.getElementById('pkg-offer-modal');
    const open = document.getElementById('pkg-offer-open');

    if (!modal || !open) {
        return;
    }

    open.addEventListener('click', () => modal.showModal());
    modal.querySelectorAll('[data-offer-close]').forEach((button) => {
        button.addEventListener('click', () => modal.close());
    });
})();
