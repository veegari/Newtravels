// Sorting and property-type filter for the vacation rental results. Every rental is
// already in the page, so none of this asks the server again.

function initVacationRentals(root) {
    const list = root.querySelector('[data-list]');
    if (!list) return;

    const cards = [...list.querySelectorAll('[data-rental]')];
    const chips = [...root.querySelectorAll('[data-kind]')].filter((chip) => chip.tagName === 'BUTTON');
    const sorter = root.querySelector('[data-sort]');
    const count = root.querySelector('[data-count]');
    const none = root.querySelector('[data-none]');
    let kind = '';

    const number = (card, key) => Number(card.dataset[key]);
    const order = {
        recommended: (a, b) => number(a, 'rank') - number(b, 'rank'),
        cheapest: (a, b) => number(a, 'price') - number(b, 'price') || number(a, 'rank') - number(b, 'rank'),
        priciest: (a, b) => number(b, 'price') - number(a, 'price') || number(a, 'rank') - number(b, 'rank'),
        bedrooms: (a, b) => number(b, 'bedrooms') - number(a, 'bedrooms') || number(a, 'price') - number(b, 'price'),
    };

    const update = () => {
        const matches = cards.filter((card) => kind === '' || card.dataset.kind === kind).sort(order[sorter?.value] ?? order.recommended);
        const shown = new Set(matches);
        list.append(...matches);
        cards.forEach((card) => { card.hidden = !shown.has(card); });
        if (count) count.textContent = String(matches.length);
        if (none) none.hidden = matches.length > 0;
    };

    sorter?.addEventListener('change', update);
    chips.forEach((chip) => chip.addEventListener('click', () => {
        kind = chip.dataset.kind;
        chips.forEach((other) => other.classList.toggle('is-on', other === chip));
        update();
    }));
}

document.querySelectorAll('[data-vr]').forEach(initVacationRentals);
