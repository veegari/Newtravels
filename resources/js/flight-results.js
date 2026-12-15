// Sorting, filtering and "show more" for the flight results. All offers are
// already in the page, so none of this calls the supplier again.

const PAGE_SIZE = 15;
const timeOfDay = (minutes) => (minutes < 720 ? 'morning' : minutes < 1080 ? 'afternoon' : 'evening');

function initFlightResults(root) {
    const list = root.querySelector('[data-list]');
    if (!list) return;

    const cards = [...list.querySelectorAll('[data-flight]')];
    const filters = [...root.querySelectorAll('[data-filter]')];
    const sorts = [...root.querySelectorAll('[data-sort]')];
    const resets = [...root.querySelectorAll('[data-filter-reset]')];
    const toggle = root.querySelector('[data-filter-toggle]');
    const more = root.querySelector('[data-more]');
    let sort = 'best';
    let limit = PAGE_SIZE;

    const number = (card, key) => (card.dataset[key] === '' ? Infinity : Number(card.dataset[key]));
    const order = {
        best: (a, b) => number(a, 'rank') - number(b, 'rank'),
        cheapest: (a, b) => number(a, 'price') - number(b, 'price') || number(a, 'duration') - number(b, 'duration'),
        fastest: (a, b) => number(a, 'duration') - number(b, 'duration') || number(a, 'price') - number(b, 'price'),
    };

    const update = () => {
        const chosen = {};
        filters.filter((input) => input.checked).forEach((input) => {
            (chosen[input.dataset.filter] ??= new Set()).add(input.value);
        });
        const matches = cards.filter((card) => (
            (!chosen.stops || chosen.stops.has(card.dataset.stops))
            && (!chosen.airline || chosen.airline.has(card.dataset.airline))
            && (!chosen.supplier || chosen.supplier.has(card.dataset.supplier))
            && (!chosen.time || chosen.time.has(timeOfDay(Number(card.dataset.depart))))
        )).sort(order[sort]);

        const shown = new Set(matches.slice(0, limit));
        list.append(...matches);
        cards.forEach((card) => { card.hidden = !shown.has(card); });

        const total = cards.length;
        const noun = total === 1 ? 'flight' : 'flights';
        root.querySelector('[data-count]').textContent = matches.length === total ? `${total} ${noun}` : `${matches.length} of ${total} ${noun}`;
        root.querySelector('[data-no-match]').hidden = matches.length > 0;
        more.hidden = matches.length <= limit;
        more.textContent = `Show more flights (${matches.length - shown.size} left)`;

        const active = filters.filter((input) => input.checked).length;
        root.querySelector('[data-filter-count]').textContent = active ? String(active) : '';
        resets.forEach((button) => { button.disabled = !active; });
    };

    filters.forEach((input) => input.addEventListener('change', () => {
        limit = PAGE_SIZE;
        update();
    }));
    sorts.forEach((button) => button.addEventListener('click', () => {
        sort = button.dataset.sort;
        limit = PAGE_SIZE;
        sorts.forEach((item) => item.setAttribute('aria-pressed', String(item === button)));
        update();
    }));
    resets.forEach((button) => button.addEventListener('click', () => {
        filters.forEach((input) => { input.checked = false; });
        limit = PAGE_SIZE;
        update();
    }));
    more.addEventListener('click', () => {
        limit += PAGE_SIZE;
        update();
    });
    toggle.addEventListener('click', () => {
        const open = toggle.getAttribute('aria-expanded') !== 'true';
        toggle.setAttribute('aria-expanded', String(open));
    });

    // Sort and filter controls stay hidden until this script can run them.
    root.classList.add('is-ready');
    update();
    window.addEventListener('pageshow', update);
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-flight-results]').forEach(initFlightResults);
});
