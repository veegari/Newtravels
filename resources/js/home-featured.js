// Homepage featured sections: the city chips (hotels, vacation rentals) and the For rent / For sale
// tabs (houses) show or hide the cards of one section. "All" shows the first few cards.
document.querySelectorAll('[data-featured]').forEach((section) => {
    const chips = [...section.querySelectorAll('[data-filter]')];
    const cards = [...section.querySelectorAll('[data-group]')];
    const none = section.querySelector('[data-featured-none]');
    const limit = Number(section.dataset.limit) || 8;

    if (chips.length === 0) {
        return;
    }

    const show = (chip) => {
        const filter = chip.dataset.filter;
        let matched = 0;
        let shown = 0;

        cards.forEach((card) => {
            const match = filter === 'all' || card.dataset.group === filter;
            const visible = match && shown < limit;
            matched += match ? 1 : 0;
            shown += visible ? 1 : 0;
            card.hidden = !visible;
        });

        chips.forEach((other) => other.setAttribute('aria-pressed', other === chip ? 'true' : 'false'));

        if (none) {
            none.hidden = matched > 0;
            none.textContent = matched > 0 ? '' : (chip.dataset.none || '');
        }
    };

    chips.forEach((chip) => chip.addEventListener('click', () => show(chip)));
});
