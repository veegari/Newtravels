// Flight checkout: countdown, "same as contact", the seat map, extras totals and double-submit protection.
// It only runs on pages that have a [data-ck] root, so it is safe to load everywhere.
(function () {
    'use strict';

    const root = document.querySelector('[data-ck]');
    if (!root) {
        return;
    }

    const money = (currency, amount) => currency + ' ' + amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const form = root.querySelector('[data-ck-form]');

    /* ---- Countdown ---- */
    const timer = root.querySelector('[data-ck-timer]');
    const expired = root.querySelector('[data-ck-expired]');
    if (timer) {
        // Count from the server's clock so a wrong clock on the phone does not shorten or stretch the time.
        const total = Number(timer.dataset.total) || 600;
        const left = Number(timer.dataset.expires) - Number(timer.dataset.now);
        const startedAt = performance.now();
        const label = timer.querySelector('[data-ck-time]');
        const bar = timer.querySelector('[data-ck-bar]');
        let interval = null;

        const tick = () => {
            const remaining = Math.max(0, Math.round(left - (performance.now() - startedAt) / 1000));
            const minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
            const seconds = String(remaining % 60).padStart(2, '0');
            label.textContent = minutes + ':' + seconds;
            bar.style.width = Math.min(100, (remaining / total) * 100) + '%';
            timer.classList.toggle('is-low', remaining <= 120);

            if (remaining === 0) {
                clearInterval(interval);
                if (expired) {
                    expired.hidden = false;
                }
                root.querySelectorAll('[data-ck-submit], [data-ck-skip]').forEach((button) => {
                    button.disabled = true;
                });
            }
        };
        interval = setInterval(tick, 1000);
        tick();
    }

    if (!form) {
        return;
    }

    /* ---- Passengers: copy the contact name into the lead traveller ---- */
    const same = form.querySelector('[data-ck-same]');
    if (same) {
        const contactFirst = form.querySelector('[data-ck-contact="first"]');
        const contactLast = form.querySelector('[data-ck-contact="last"]');
        const paxFirst = form.querySelector('[data-ck-pax="0-first"]');
        const paxLast = form.querySelector('[data-ck-pax="0-last"]');
        const copy = () => {
            if (same.checked) {
                paxFirst.value = contactFirst.value;
                paxLast.value = contactLast.value;
            }
        };
        same.addEventListener('change', copy);
        [contactFirst, contactLast].forEach((input) => input.addEventListener('input', copy));
    }

    /* ---- Show the first mistake the server found ---- */
    const firstError = form.querySelector('.has-error input, .has-error select');
    if (firstError) {
        firstError.scrollIntoView({ block: 'center', behavior: 'smooth' });
        firstError.focus({ preventScroll: true });
    }

    /* ---- Running total of seats and extras ---- */
    const price = root.querySelector('[data-ck-price]');
    const baseAmount = price ? Number(price.dataset.base) : 0;
    const currency = price ? price.dataset.currency : '';
    const grandEl = root.querySelector('[data-ck-grand]');
    const extrasEl = root.querySelector('[data-ck-extras]');
    const extrasRow = root.querySelector('[data-ck-extras-row]');
    const barTotal = root.querySelector('[data-ck-bar-total]');
    const estimate = root.querySelector('[data-ck-estimate]');
    const seatState = new Map(); // group -> Map(traveller -> seat button)

    const refreshTotals = () => {
        if (!price) {
            return;
        }
        let extras = 0;
        let count = 0;
        const add = (amount, itemCurrency) => {
            count += 1;
            // An extra priced in another currency is not added up; the airline confirms the real total next.
            if (!itemCurrency || itemCurrency === currency) {
                extras += amount;
            }
        };
        seatState.forEach((byTraveller) => byTraveller.forEach((seat) => add(Number(seat.dataset.price) || 0, seat.dataset.currency)));
        form.querySelectorAll('[data-ck-extra]:checked').forEach((radio) => {
            if (radio.value !== '') {
                add(Number(radio.dataset.price) || 0, radio.dataset.currency);
            }
        });

        const grand = baseAmount + extras;
        if (grandEl) grandEl.textContent = money(currency, grand);
        if (barTotal) barTotal.textContent = money(currency, grand);
        if (extrasEl) extrasEl.textContent = money(currency, extras);
        if (extrasRow) extrasRow.hidden = count === 0;
        if (estimate) estimate.hidden = count === 0;
    };

    form.querySelectorAll('[data-ck-extra]').forEach((radio) => radio.addEventListener('change', refreshTotals));

    /* ---- Seat maps ---- */
    form.querySelectorAll('[data-ck-seats]').forEach((picker) => {
        const section = picker.closest('[data-ck-group]');
        const group = section.dataset.ckGroup;
        const pax = Number(picker.dataset.pax);
        const tabs = Array.from(picker.querySelectorAll('[data-ck-tab]'));
        const seats = Array.from(picker.querySelectorAll('button[data-ck-seat]'));
        const info = picker.querySelector('[data-ck-seat-info]');
        const chosen = new Map(); // traveller -> seat button
        seatState.set(group, chosen);
        let active = 0;

        const inputFor = (traveller) => section.querySelector('[data-ck-input="' + traveller + '"]');

        const showInfo = (seat) => {
            const cost = Number(seat.dataset.price) || 0;
            const traits = seat.dataset.traits ? seat.dataset.traits.split(', ').join(' · ') : '';
            const title = document.createElement('strong');
            title.textContent = 'Seat ' + seat.dataset.label;
            const detail = document.createElement('span');
            detail.textContent = (traits ? traits.charAt(0).toUpperCase() + traits.slice(1) + ' · ' : '') + (cost > 0 ? money(seat.dataset.currency, cost) : 'No extra charge');
            info.replaceChildren(title, detail);
        };

        const setActive = (traveller) => {
            active = traveller;
            tabs.forEach((tab, index) => {
                tab.classList.toggle('is-active', index === traveller);
                tab.setAttribute('aria-selected', index === traveller ? 'true' : 'false');
            });
        };

        const paint = () => {
            const owners = new Map();
            chosen.forEach((seat, traveller) => owners.set(seat, traveller));
            seats.forEach((seat) => {
                const owner = owners.get(seat);
                seat.classList.toggle('is-selected', owner !== undefined);
                seat.setAttribute('aria-pressed', owner !== undefined ? 'true' : 'false');
                if (owner !== undefined) {
                    seat.dataset.owner = String(owner + 1);
                } else {
                    delete seat.dataset.owner;
                }
            });
            for (let traveller = 0; traveller < pax; traveller += 1) {
                const seat = chosen.get(traveller);
                const cost = seat ? Number(seat.dataset.price) || 0 : 0;
                inputFor(traveller).value = seat ? seat.dataset.id : '';
                tabs[traveller].classList.toggle('has-seat', Boolean(seat));
                tabs[traveller].querySelector('[data-ck-tab-seat]').textContent = seat ? 'Seat ' + seat.dataset.label : 'Choose a seat';
                const row = picker.querySelector('[data-ck-chosen-row="' + traveller + '"]');
                row.classList.toggle('has-seat', Boolean(seat));
                row.querySelector('[data-ck-chosen-text]').textContent = seat ? 'Seat ' + seat.dataset.label : 'No seat yet';
                row.querySelector('[data-ck-chosen-price]').textContent = seat ? (cost > 0 ? money(seat.dataset.currency, cost) : 'Free') : '';
                row.querySelector('[data-ck-clear]').hidden = !seat;
            }
            refreshTotals();
        };

        const choose = (seat) => {
            // A seat that already belongs to another traveller is never taken from them silently:
            // tapping it just switches to that traveller, who can then change or remove it.
            for (const [traveller, other] of chosen) {
                if (other === seat && traveller !== active) {
                    setActive(traveller);
                    showInfo(seat);
                    return;
                }
            }
            if (chosen.get(active) === seat) {
                chosen.delete(active);
            } else {
                chosen.set(active, seat);
                // Move on to the next traveller who still needs a seat.
                for (let step = 1; step < pax; step += 1) {
                    const next = (active + step) % pax;
                    if (!chosen.has(next)) {
                        setActive(next);
                        break;
                    }
                }
            }
            showInfo(seat);
            paint();
        };

        const KEYS = { ArrowLeft: ['c', -1], ArrowRight: ['c', 1], ArrowUp: ['r', -1], ArrowDown: ['r', 1] };
        seats.forEach((seat, index) => {
            seat.tabIndex = index === 0 ? 0 : -1;
            seat.addEventListener('click', () => choose(seat));
            seat.addEventListener('mouseenter', () => showInfo(seat));
            seat.addEventListener('focus', () => showInfo(seat));
            seat.addEventListener('keydown', (event) => {
                // Arrow keys move between seats, so keyboard users do not tab through every row.
                const move = KEYS[event.key];
                if (!move) return;
                event.preventDefault();
                const row = Number(seat.dataset.r);
                const column = Number(seat.dataset.c);
                const [axis, direction] = move;
                const ahead = seats
                    .map((other) => ({ other, r: Number(other.dataset.r), c: Number(other.dataset.c) }))
                    .filter((item) => (axis === 'c' ? item.r === row && (item.c - column) * direction > 0 : item.c === column && (item.r - row) * direction > 0))
                    .sort((a, b) => (axis === 'c' ? Math.abs(a.c - column) - Math.abs(b.c - column) : Math.abs(a.r - row) - Math.abs(b.r - row)));
                if (ahead[0]) {
                    seats.forEach((other) => { other.tabIndex = -1; });
                    ahead[0].other.tabIndex = 0;
                    ahead[0].other.focus();
                }
            });
        });

        tabs.forEach((tab, index) => tab.addEventListener('click', () => setActive(index)));
        picker.querySelectorAll('[data-ck-clear]').forEach((button) => button.addEventListener('click', () => {
            chosen.delete(Number(button.dataset.ckClear));
            paint();
        }));

        // Skipping extras clears every pick, even though the server ignores them too.
        const skip = form.querySelector('[data-ck-skip]');
        if (skip) {
            skip.addEventListener('click', () => { chosen.clear(); paint(); });
        }
    });

    /* ---- Stop double submits: each submit reserves something with the airline ---- */
    form.addEventListener('submit', (event) => {
        const submitter = event.submitter;
        if (form.dataset.submitting === '1') {
            event.preventDefault();
            return;
        }
        form.dataset.submitting = '1';
        if (submitter && submitter.matches('[data-ck-submit]')) {
            submitter.classList.add('is-busy');
            submitter.setAttribute('aria-busy', 'true');
            submitter.textContent = submitter.dataset.busyLabel || 'Please wait…';
        }
    });
    window.addEventListener('pageshow', (event) => {
        // Coming back with the browser's back button must not leave the form stuck.
        if (event.persisted) {
            form.dataset.submitting = '';
            form.querySelectorAll('.is-busy').forEach((button) => button.classList.remove('is-busy'));
        }
    });
}());
