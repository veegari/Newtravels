// Homepage travel search. Every control writes to a named input, so the forms
// submit to the Laravel search routes as ordinary GET requests.

const dateText = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
const monthText = new Intl.DateTimeFormat('en-US', { month: 'long', year: 'numeric' });

// Dates are handled at midday so that time zones never shift the day.
const toIso = (date) => [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
const fromIso = (value) => {
    if (!value) return null;
    const [year, month, day] = value.split('-').map(Number);
    return new Date(year, month - 1, day, 12);
};
const addDays = (value, days) => {
    const date = fromIso(value);
    date.setDate(date.getDate() + days);
    return toIso(date);
};
const plural = (count, one, many) => `${count} ${count === 1 ? one : many}`;

function initTravelSearch(root) {
    const tabs = [...root.querySelectorAll('[data-search-tab]')];
    const panels = [...root.querySelectorAll('[data-search-panel]')];
    const message = root.querySelector('[data-message]');
    let openHost = null;

    const showMessage = (text) => {
        message.textContent = text;
        message.hidden = !text;
    };

    /* Dropdowns: only one is open at a time. */
    const close = (returnFocus = false) => {
        if (!openHost) return;
        openHost.querySelector('[data-popover]').hidden = true;
        const trigger = openHost.querySelector('[data-trigger]');
        trigger.setAttribute('aria-expanded', 'false');
        if (returnFocus) trigger.focus();
        openHost = null;
    };

    const open = (host) => {
        close();
        const popover = host.querySelector('[data-popover]');
        popover.hidden = false;
        popover.classList.remove('is-right');
        if (popover.getBoundingClientRect().right > document.documentElement.clientWidth - 8) {
            popover.classList.add('is-right');
        }
        host.querySelector('[data-trigger]').setAttribute('aria-expanded', 'true');
        openHost = host;
    };

    /* Tabs */
    const activate = (name, focus = false) => {
        close();
        showMessage('');
        tabs.forEach((tab) => {
            const active = tab.dataset.searchTab === name;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            if (active && focus) tab.focus();
        });
        panels.forEach((panel) => { panel.hidden = panel.dataset.searchPanel !== name; });
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab.dataset.searchTab));
        tab.addEventListener('keydown', (event) => {
            const moves = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1 };
            if (!(event.key in moves)) return;
            event.preventDefault();
            activate(tabs[(moves[event.key] + tabs.length) % tabs.length].dataset.searchTab, true);
        });
    });

    /* Option lists: cabin, nationality and pick-up / drop-off time. */
    root.querySelectorAll('[data-select]').forEach((host) => {
        const trigger = host.querySelector('[data-trigger]');
        const input = host.querySelector('[data-value]');
        const options = [...host.querySelectorAll('[data-option]')];

        trigger.addEventListener('click', () => {
            if (openHost === host) return close();
            open(host);
            const selected = options.find((option) => option.dataset.option === input.value) ?? options[0];
            selected.parentElement.scrollTop = selected.offsetTop - 80;
            selected.focus({ preventScroll: true });
        });

        options.forEach((option, index) => {
            option.addEventListener('click', () => {
                input.value = option.dataset.option;
                host.querySelector('[data-text]').textContent = option.textContent.trim();
                options.forEach((item) => item.setAttribute('aria-selected', String(item === option)));
                close(true);
            });
            option.addEventListener('keydown', (event) => {
                const moves = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: options.length - 1 };
                if (!(event.key in moves)) return;
                event.preventDefault();
                options[Math.max(0, Math.min(options.length - 1, moves[event.key]))].focus();
            });
        });
    });

    /* Guest, passenger and traveller counters. */
    root.querySelectorAll('[data-party]').forEach((host) => {
        const steps = [...host.querySelectorAll('[data-step]')];
        const field = (name) => steps.find((step) => step.dataset.step === name)?.querySelector('input');
        const count = (name) => Number(field(name)?.value ?? 0);
        const set = (name, value) => {
            field(name).value = String(value);
            field(name).parentElement.querySelector('output').textContent = String(value);
        };

        const refresh = () => {
            const type = host.dataset.party;
            let text;
            if (type === 'passengers') {
                text = plural(count('travellers'), 'Passenger', 'Passengers');
            } else if (type === 'beds') {
                const bedrooms = count('bedrooms');
                text = bedrooms ? `${bedrooms}+ ${bedrooms === 1 ? 'Bedroom' : 'Bedrooms'}` : 'Any bedrooms';
            } else if (type === 'stay') {
                const bedrooms = count('bedrooms');
                text = `${plural(count('adults') + count('children'), 'Guest', 'Guests')}, ${bedrooms ? `${bedrooms}+ ${bedrooms === 1 ? 'Bedroom' : 'Bedrooms'}` : 'Any bedrooms'}`;
            } else if (type === 'guests') {
                text = `${plural(count('adults') + count('children'), 'Guest', 'Guests')}, ${plural(count('rooms'), 'Room', 'Rooms')}`;
            } else {
                text = plural(count('adults'), 'Adult', 'Adults');
                if (count('children')) text += `, ${plural(count('children'), 'Child', 'Children')}`;
            }
            host.querySelector('[data-text]').textContent = text;

            steps.forEach((step) => {
                const name = step.dataset.step;
                let min = Number(step.dataset.min);
                // Each room needs at least one adult.
                if (name === 'adults' && field('rooms')) min = Math.max(min, count('rooms'));
                step.querySelector('[data-delta="-1"]').disabled = count(name) <= min;
                step.querySelector('[data-delta="1"]').disabled = count(name) >= Number(step.dataset.max);
            });
        };

        host.querySelector('[data-trigger]').addEventListener('click', () => (openHost === host ? close() : open(host)));
        steps.forEach((step) => {
            step.querySelectorAll('[data-delta]').forEach((button) => {
                button.addEventListener('click', () => {
                    const name = step.dataset.step;
                    set(name, count(name) + Number(button.dataset.delta));
                    if (name === 'rooms' && count('rooms') > count('adults')) set('adults', count('rooms'));
                    refresh();
                });
            });
        });
        host.refresh = () => {
            steps.forEach((step) => set(step.dataset.step, Number(step.querySelector('input').value)));
            refresh();
        };
        refresh();
    });

    /* Date fields with a calendar. */
    const showDate = (input) => {
        const host = input.closest('[data-date]');
        host.querySelector('[data-text]').textContent = input.value ? dateText.format(fromIso(input.value)) : '';
        host.classList.remove('is-invalid');
    };

    // Keeps check-out, drop-off and return dates valid when the start date changes.
    const syncEndDate = (start) => {
        const end = start.closest('form').querySelector('[data-end]');
        if (!end || !start.value) return;
        const gap = Number(end.dataset.end);
        end.min = addDays(start.value, gap);
        if (end.value && end.value < end.min) {
            // Stays and cars need a later day; a flight return is left for the visitor to choose.
            end.value = gap ? end.min : '';
            showDate(end);
        }
    };

    const drawCalendar = (host, month, focusDay = null) => {
        const input = host.querySelector('[data-value]');
        const popover = host.querySelector('[data-popover]');
        const min = input.min;
        const button = (label, text) => {
            const element = document.createElement('button');
            element.type = 'button';
            element.textContent = text;
            element.setAttribute('aria-label', label);
            return element;
        };

        const head = document.createElement('div');
        head.className = 'ts-cal-head';
        const previous = button('Previous month', '‹');
        const next = button('Next month', '›');
        const title = document.createElement('strong');
        title.textContent = monthText.format(month);
        previous.disabled = Boolean(min) && toIso(new Date(month.getFullYear(), month.getMonth(), 0, 12)) < min;
        previous.addEventListener('click', () => drawCalendar(host, new Date(month.getFullYear(), month.getMonth() - 1, 1, 12)));
        next.addEventListener('click', () => drawCalendar(host, new Date(month.getFullYear(), month.getMonth() + 1, 1, 12)));
        head.append(previous, title, next);

        const grid = document.createElement('div');
        grid.className = 'ts-cal-grid';
        ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'].forEach((name) => {
            const cell = document.createElement('span');
            cell.textContent = name;
            grid.append(cell);
        });
        for (let blank = 0; blank < month.getDay(); blank++) grid.append(document.createElement('span'));

        const days = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
        for (let number = 1; number <= days; number++) {
            const date = new Date(month.getFullYear(), month.getMonth(), number, 12);
            const value = toIso(date);
            const cell = button(dateText.format(date), String(number));
            cell.dataset.day = value;
            cell.disabled = Boolean(min) && value < min;
            if (value === input.value) {
                cell.classList.add('is-selected');
                cell.setAttribute('aria-current', 'date');
            }
            cell.addEventListener('click', () => {
                input.value = value;
                showDate(input);
                if (input.hasAttribute('data-start')) syncEndDate(input);
                close(true);
            });
            cell.addEventListener('keydown', (event) => {
                const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
                if (!step) return;
                event.preventDefault();
                const target = addDays(value, step);
                if (min && target < min) return;
                const day = fromIso(target);
                drawCalendar(host, new Date(day.getFullYear(), day.getMonth(), 1, 12), target);
            });
            grid.append(cell);
        }

        popover.replaceChildren(head, grid);
        if (focusDay) popover.querySelector(`[data-day="${focusDay}"]`)?.focus();
    };

    const openCalendar = (host) => {
        const input = host.querySelector('[data-value]');
        const shown = fromIso(input.value || input.min) ?? new Date();
        drawCalendar(host, new Date(shown.getFullYear(), shown.getMonth(), 1, 12));
        open(host);
        host.querySelector('.is-selected, [data-day]:not(:disabled)')?.focus({ preventScroll: true });
    };

    root.querySelectorAll('[data-date]').forEach((host) => {
        host.querySelector('[data-trigger]').addEventListener('click', () => (openHost === host ? close() : openCalendar(host)));
    });

    /* Flight city / airport autocomplete. Only a selected suggestion submits an IATA code. */
    // The flights form is missing on pages that show another form on its own (for example /hotels).
    const flights = root.querySelector('[data-search-panel="flights"]');
    let activePlaceField = null;
    let closePlaceLists = () => {};
    let setTrip = () => {};
    let tripInput = null;
    if (flights) {
        const placeFields = [...flights.querySelectorAll('[data-place-field]')];
        const placeEndpoint = flights.dataset.placeEndpoint || '/flight-places';

        closePlaceLists = (except = null) => {
            placeFields.forEach((field) => {
                if (field === except) return;
                field.querySelector('[data-place-list]').hidden = true;
                field.querySelector('[data-place-input]').setAttribute('aria-expanded', 'false');
            });
            if (!except) activePlaceField = null;
        };

        const renderPlaceSuggestions = (field, places, query) => {
            const list = field.querySelector('[data-place-list]');
            list.replaceChildren();
            if (!places.length) {
                const empty = document.createElement('div');
                empty.className = 'ts-place-empty';
                empty.textContent = query.length < 2 ? 'Type at least 2 characters' : 'No matching cities or airports found';
                list.append(empty);
            } else {
                places.forEach((place) => {
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.className = 'ts-place-option';
                    option.setAttribute('role', 'option');
                    option.dataset.code = place.iata_code;
                    const city = place.city_name || place.name || place.iata_code;
                    const isCity = place.type === 'city';
                    const title = document.createElement('strong');
                    title.textContent = isCity ? `${city} (${place.iata_code})` : `${city} — ${place.name || 'Airport'} (${place.iata_code})`;
                    const meta = document.createElement('small');
                    meta.textContent = `${isCity ? 'City' : 'Airport'}${place.country_code ? ` · ${place.country_code}` : ''}`;
                    option.append(title, meta);
                    option.addEventListener('click', () => {
                        field.querySelector('[data-place-input]').value = isCity ? city : `${city} — ${place.name || place.iata_code}`;
                        field.querySelector('[data-place-code]').value = place.iata_code;
                        field.classList.remove('is-invalid');
                        list.hidden = true;
                        field.querySelector('[data-place-input]').setAttribute('aria-expanded', 'false');
                        activePlaceField = null;
                    });
                    list.append(option);
                });
            }
            list.hidden = false;
            field.querySelector('[data-place-input]').setAttribute('aria-expanded', 'true');
            activePlaceField = field;
        };

        placeFields.forEach((field) => {
            const input = field.querySelector('[data-place-input]');
            const code = field.querySelector('[data-place-code]');
            const list = field.querySelector('[data-place-list]');
            let placeTimer = null;
            let placeRequest = null;
            input.setAttribute('aria-haspopup', 'listbox');
            input.setAttribute('aria-expanded', 'false');

            input.addEventListener('input', () => {
                code.value = '';
                field.classList.remove('is-invalid');
                const query = input.value.trim();
                clearTimeout(placeTimer);
                if (query.length < 2) {
                    list.hidden = true;
                    return;
                }
                placeTimer = setTimeout(async () => {
                    if (placeRequest) placeRequest.abort();
                    placeRequest = new AbortController();
                    try {
                        const response = await fetch(`${placeEndpoint}?query=${encodeURIComponent(query)}`, {
                            headers: { Accept: 'application/json' },
                            signal: placeRequest.signal,
                        });
                        const payload = await response.json();
                        if (!response.ok) throw new Error(payload.message || 'Suggestions unavailable');
                        if (input.value.trim() === query) renderPlaceSuggestions(field, payload.places || [], query);
                    } catch (error) {
                        if (error.name !== 'AbortError' && input.value.trim() === query) {
                            renderPlaceSuggestions(field, [], query);
                        }
                    }
                }, 220);
            });

            input.addEventListener('focus', () => {
                if (input.value.trim().length >= 2 && !code.value) input.dispatchEvent(new Event('input'));
            });
            input.addEventListener('keydown', (event) => {
                const options = [...list.querySelectorAll('[role="option"]')];
                if (event.key === 'ArrowDown' && !list.hidden && options.length) {
                    event.preventDefault();
                    options[0].focus();
                } else if (event.key === 'Escape') {
                    list.hidden = true;
                    input.setAttribute('aria-expanded', 'false');
                } else if (event.key === 'Enter' && !list.hidden && options.length) {
                    event.preventDefault();
                    options[0].click();
                }
            });
            list.addEventListener('keydown', (event) => {
                const options = [...list.querySelectorAll('[role="option"]')];
                const index = options.indexOf(document.activeElement);
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    options[Math.max(0, Math.min(options.length - 1, index + (event.key === 'ArrowDown' ? 1 : -1)))].focus();
                } else if (event.key === 'Escape') {
                    list.hidden = true;
                    input.focus();
                }
            });
        });

        /* Flights: one way / round trip, and swapping the two places. */
        tripInput = flights.querySelector('[data-trip-value]');
        setTrip = (type) => {
            const round = type === 'round_trip';
            tripInput.value = type;
            flights.querySelectorAll('[data-trip]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.trip === type)));
            flights.querySelectorAll('[data-return]').forEach((element) => { element.hidden = !round; });
            flights.querySelector('[name="return_date"]').disabled = !round;
            flights.querySelector('[data-flight-dates]').classList.toggle('is-round', round);
        };
        flights.querySelectorAll('[data-trip]').forEach((button) => {
            button.addEventListener('click', () => {
                close();
                setTrip(button.dataset.trip);
            });
        });
        flights.querySelector('[data-swap]').addEventListener('click', () => {
            const originField = flights.querySelector('[data-place-field]:first-child');
            const destinationField = flights.querySelector('[data-place-field]:last-child');
            const originText = originField.querySelector('[data-place-input]');
            const destinationText = destinationField.querySelector('[data-place-input]');
            const originCode = originField.querySelector('[data-place-code]');
            const destinationCode = destinationField.querySelector('[data-place-code]');
            [originText.value, destinationText.value] = [destinationText.value, originText.value];
            [originCode.value, destinationCode.value] = [destinationCode.value, originCode.value];
            closePlaceLists();
        });

        flights.addEventListener('submit', (event) => {
            const incomplete = placeFields.find((field) => !field.querySelector('[data-place-code]').value);
            if (incomplete) {
                event.preventDefault();
                incomplete.classList.add('is-invalid');
                incomplete.querySelector('[data-place-input]').focus();
                incomplete.querySelector('[data-place-input]').dispatchEvent(new Event('input'));
                showMessage('Choose a departure and arrival city or airport from the suggestions.');
            }
        });
    }

    /* Submit: required dates, then the flight notice. */
    panels.forEach((panel) => {
        panel.addEventListener('submit', (event) => {
            const missing = [...panel.querySelectorAll('[data-required]')].find((input) => !input.disabled && !input.value);
            if (missing) {
                event.preventDefault();
                const host = missing.closest('[data-date]');
                openCalendar(host);
                host.classList.add('is-invalid');
                return;
            }
            // Flight searches now submit to the read-only Duffel sandbox results route.
        });
    });

    document.addEventListener('click', (event) => {
        // composedPath still lists the calendar after it redraws itself.
        if (openHost && !event.composedPath().includes(openHost)) close();
        if (activePlaceField && !event.composedPath().includes(activePlaceField)) closePlaceLists();
    });
    root.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') close(true);
    });
    root.addEventListener('focusout', (event) => {
        if (openHost && event.relatedTarget && !openHost.contains(event.relatedTarget)) close();
    });

    // Browsers restore form values on "Back"; redraw the visible text to match.
    window.addEventListener('pageshow', () => {
        if (tripInput) setTrip(tripInput.value);
        root.querySelectorAll('[data-date] [data-value]').forEach(showDate);
        root.querySelectorAll('[data-party]').forEach((host) => host.refresh());
        root.querySelectorAll('[data-select]').forEach((host) => {
            const value = host.querySelector('[data-value]').value;
            const option = host.querySelector(`[data-option="${value}"]`);
            if (option) host.querySelector('[data-text]').textContent = option.textContent.trim();
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-travel-search]').forEach(initTravelSearch);
});
