import './bootstrap';


// Storefront search tabs. Managed hotel, tour and car searches submit to Laravel GET routes;
// flight search remains a clear placeholder until a supplier is connected.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-travel-search]').forEach((search) => {
        const tabs = [...search.querySelectorAll('[data-search-tab]')];
        const panels = [...search.querySelectorAll('[data-search-panel]')];
        const feedback = search.querySelector('[data-search-feedback]');
        let panelTransitionTimer = null;

        const activate = (name, focus = false) => {
            const nextPanel = panels.find((panel) => panel.dataset.searchPanel === name);
            if (!nextPanel) return;

            tabs.forEach((tab) => {
                const active = tab.dataset.searchTab === name;
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
                tab.tabIndex = active ? 0 : -1;
                if (active && focus) tab.focus();
            });

            window.clearTimeout(panelTransitionTimer);
            const outgoingPanels = panels.filter((panel) => panel !== nextPanel && !panel.hidden);
            outgoingPanels.forEach((panel) => {
                panel.classList.remove('is-entering');
                panel.classList.add('is-leaving');
                panel.setAttribute('aria-hidden', 'true');
            });

            if (nextPanel.hidden) {
                nextPanel.hidden = false;
                nextPanel.classList.remove('is-leaving');
                nextPanel.classList.add('is-entering');
            }
            nextPanel.classList.add('is-active');
            nextPanel.setAttribute('aria-hidden', 'false');

            panelTransitionTimer = window.setTimeout(() => {
                panels.forEach((panel) => {
                    if (panel !== nextPanel) {
                        panel.hidden = true;
                        panel.classList.remove('is-active', 'is-leaving', 'is-entering');
                    }
                });
            }, outgoingPanels.length ? 155 : 0);

            if (feedback) {
                feedback.textContent = 'Hotel, tour and car searches use managed inventory. Flight supplier connection will follow.';
            }
        };

        panels.forEach((panel) => {
            panel.addEventListener('animationend', (event) => {
                if (event.target === panel) panel.classList.remove('is-entering', 'is-leaving');
            });
        });

        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activate(tab.dataset.searchTab));
            tab.addEventListener('keydown', (event) => {
                if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                event.preventDefault();
                let next = index;
                if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
                if (event.key === 'Home') next = 0;
                if (event.key === 'End') next = tabs.length - 1;
                activate(tabs[next].dataset.searchTab, true);
            });
        });

        const flightPanel = search.querySelector('[data-search-panel="flights"]');
        if (flightPanel) {
            const returnField = flightPanel.querySelector('.return-date-field');
            const returnInput = returnField?.querySelector('input');
            const dateRange = flightPanel.querySelector('[data-date-range]');
            const tripTypeInput = flightPanel.querySelector('[data-trip-type-value]');
            flightPanel.querySelectorAll('[data-trip-type]').forEach((button) => {
                button.addEventListener('click', () => {
                    const type = button.dataset.tripType;
                    flightPanel.querySelectorAll('[data-trip-type]').forEach((item) => item.classList.toggle('is-active', item === button));
                    if (tripTypeInput) tripTypeInput.value = type;
                    if (returnField) returnField.hidden = type !== 'round_trip';
                    if (dateRange) dateRange.classList.toggle('is-round-trip', type === 'round_trip');
                    if (returnInput) returnInput.required = type === 'round_trip';
                });
            });
            flightPanel.querySelector('[data-swap-locations]')?.addEventListener('click', () => {
                const origin = flightPanel.querySelector('[name="origin"]');
                const destination = flightPanel.querySelector('[name="destination"]');
                if (origin && destination) [origin.value, destination.value] = [destination.value, origin.value];
            });
        }

        panels.forEach((panel) => {
            if (panel.dataset.searchPanel === 'flights') {
                panel.addEventListener('submit', (event) => {
                    event.preventDefault();
                    if (!panel.reportValidity()) return;
                    if (feedback) {
                        feedback.textContent = 'Flight supplier availability is not connected yet. No search or booking has been submitted.';
                        feedback.classList.add('is-notice');
                    }
                });
            }
        });

        activate('flights');
    });

    // Keep return/check-out dates from preceding their corresponding start date.
    document.querySelectorAll('[data-travel-search] input[type="date"]').forEach((input) => {
        const panel = input.closest('[data-search-panel]');
        if (!panel) return;
        const start = panel.querySelector('input[name="departure_date"], input[name="checkin"], input[name="pickup_date"], input[name="date"]');
        const end = panel.querySelector('input[name="return_date"], input[name="checkout"]');
        if (start && end) {
            const sync = () => {
                if (start.value) {
                    end.min = start.value;
                    if (end.value && end.value < start.value) end.value = '';
                }
            };
            start.addEventListener('change', sync);
            sync();
        }
    });
});


// Custom travel-search controls: accessible listboxes and calendar popovers.
// Native form controls remain the submitted source of truth.
document.addEventListener('DOMContentLoaded', () => {
    const searchRoot = document.querySelector('[data-travel-search]');
    if (!searchRoot) return;

    const closePopovers = (except = null) => {
        searchRoot.querySelectorAll('.umepata-popover.is-open').forEach((popover) => {
            if (popover !== except) {
                popover.classList.remove('is-open');
                const trigger = popover.parentElement?.querySelector('[aria-expanded="true"]');
                trigger?.setAttribute('aria-expanded', 'false');
            }
        });
    };

    // Replace native select presentation without changing names, values or form submission.
    searchRoot.querySelectorAll('select').forEach((select) => {
        if (select.closest('.umepata-select')) return;
        const wrapper = document.createElement('span');
        wrapper.className = 'umepata-select';
        select.parentNode.insertBefore(wrapper, select);
        wrapper.appendChild(select);
        select.classList.add('umepata-native-control');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'umepata-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.textContent = select.selectedOptions[0]?.textContent || 'Select';
        wrapper.appendChild(trigger);

        const popover = document.createElement('div');
        popover.className = 'umepata-popover umepata-select-popover';
        popover.setAttribute('role', 'listbox');
        popover.setAttribute('aria-label', select.getAttribute('aria-label') || select.name || 'Options');
        wrapper.appendChild(popover);

        const renderOptions = () => {
            popover.replaceChildren();
            [...select.options].forEach((option, index) => {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'umepata-option';
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', option.selected ? 'true' : 'false');
                item.disabled = option.disabled;
                item.style.setProperty('--option-index', index);
                item.textContent = option.textContent;
                item.addEventListener('click', () => {
                    select.value = option.value;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    trigger.textContent = option.textContent;
                    renderOptions();
                    closePopovers();
                    trigger.setAttribute('aria-expanded', 'false');
                    trigger.focus();
                });
                popover.appendChild(item);
            });
        };
        renderOptions();
        select.addEventListener('change', () => {
            trigger.textContent = select.selectedOptions[0]?.textContent || 'Select';
            renderOptions();
        });
        trigger.addEventListener('click', () => {
            const open = !popover.classList.contains('is-open');
            closePopovers();
            if (open) {
                popover.classList.add('is-open');
                trigger.setAttribute('aria-expanded', 'true');
                popover.querySelector('[aria-selected="true"]:not(:disabled), .umepata-option:not(:disabled)')?.focus();
            }
        });
        trigger.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                trigger.click();
            }
        });
        popover.addEventListener('keydown', (event) => {
            const options = [...popover.querySelectorAll('.umepata-option:not(:disabled)')];
            const current = options.indexOf(document.activeElement);
            if (event.key === 'Escape') {
                closePopovers();
                trigger.focus();
            } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                options[Math.max(0, Math.min(options.length - 1, current + (event.key === 'ArrowDown' ? 1 : -1)))]?.focus();
            } else if (event.key === 'Home' || event.key === 'End') {
                event.preventDefault();
                (event.key === 'Home' ? options[0] : options[options.length - 1])?.focus();
            }
        });
    });

    // Custom date calendars write ISO dates back to the original named inputs.
    const dateFormat = new Intl.DateTimeFormat(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    const monthFormat = new Intl.DateTimeFormat(undefined, { month: 'long', year: 'numeric' });
    const iso = (date) => [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
    const fromIso = (value) => {
        if (!value) return null;
        const [y, m, d] = value.split('-').map(Number);
        return new Date(y, m - 1, d, 12);
    };
    const makeCalendar = (input, wrapper, trigger) => {
        const popover = document.createElement('div');
        popover.className = 'umepata-popover umepata-calendar';
        popover.setAttribute('role', 'dialog');
        popover.setAttribute('aria-label', 'Choose a date');
        wrapper.appendChild(popover);
        let visibleMonth = fromIso(input.value) || new Date();
        visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1, 12);

        const draw = () => {
            popover.replaceChildren();
            const header = document.createElement('div');
            header.className = 'umepata-calendar-header';
            const previous = document.createElement('button');
            previous.type = 'button'; previous.className = 'umepata-calendar-nav'; previous.textContent = '‹';
            previous.setAttribute('aria-label', 'Previous month');
            const heading = document.createElement('strong'); heading.textContent = monthFormat.format(visibleMonth);
            const next = document.createElement('button');
            next.type = 'button'; next.className = 'umepata-calendar-nav'; next.textContent = '›';
            next.setAttribute('aria-label', 'Next month');
            previous.addEventListener('click', () => { visibleMonth.setMonth(visibleMonth.getMonth() - 1); draw(); });
            next.addEventListener('click', () => { visibleMonth.setMonth(visibleMonth.getMonth() + 1); draw(); });
            header.append(previous, heading, next); popover.appendChild(header);

            const weekdays = document.createElement('div'); weekdays.className = 'umepata-calendar-grid umepata-weekdays';
            ['Su','Mo','Tu','We','Th','Fr','Sa'].forEach((day) => { const el = document.createElement('span'); el.textContent = day; weekdays.appendChild(el); });
            popover.appendChild(weekdays);
            const grid = document.createElement('div'); grid.className = 'umepata-calendar-grid';
            const first = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1, 12);
            const start = new Date(first); start.setDate(1 - first.getDay());
            const min = input.min ? fromIso(input.min) : null;
            const max = input.max ? fromIso(input.max) : null;
            const selected = input.value;
            for (let i = 0; i < 42; i++) {
                const day = new Date(start); day.setDate(start.getDate() + i);
                const value = iso(day);
                const cell = document.createElement('button');
                cell.type = 'button'; cell.className = 'umepata-calendar-day';
                cell.textContent = String(day.getDate());
                cell.disabled = (min && day < min) || (max && day > max);
                if (day.getMonth() !== visibleMonth.getMonth()) cell.classList.add('is-outside');
                if (value === selected) cell.classList.add('is-selected');
                if (value === iso(new Date())) cell.classList.add('is-today');
                cell.setAttribute('aria-label', dateFormat.format(day));
                cell.addEventListener('click', () => {
                    input.value = value;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                    trigger.textContent = dateFormat.format(day);
                    trigger.classList.add('has-value');
                    closePopovers();
                    trigger.setAttribute('aria-expanded', 'false');
                    trigger.focus();
                });
                grid.appendChild(cell);
            }
            popover.appendChild(grid);
        };
        draw();
        trigger.addEventListener('click', () => {
            const open = !popover.classList.contains('is-open');
            closePopovers();
            if (open) {
                visibleMonth = fromIso(input.value) || new Date();
                visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1, 12);
                draw(); popover.classList.add('is-open'); trigger.setAttribute('aria-expanded', 'true');
            }
        });
        input.addEventListener('change', () => {
            trigger.textContent = input.value ? dateFormat.format(fromIso(input.value)) : trigger.dataset.placeholder;
            trigger.classList.toggle('has-value', Boolean(input.value));
        });
        return popover;
    };

    searchRoot.querySelectorAll('input[type="date"]').forEach((input) => {
        const wrapper = document.createElement('span');
        wrapper.className = 'umepata-date-control';
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);
        input.classList.add('umepata-native-control');
        input.tabIndex = -1;
        input.setAttribute('aria-hidden', 'true');
        const required = input.required;
        input.required = false;
        input.dataset.customRequired = required ? 'true' : 'false';

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'umepata-date-trigger';
        trigger.dataset.placeholder = input.getAttribute('aria-label') || input.closest('label')?.querySelector('span:not(.field-icon)')?.textContent || 'Choose date';
        trigger.textContent = input.value ? dateFormat.format(fromIso(input.value)) : trigger.dataset.placeholder;
        trigger.classList.toggle('has-value', Boolean(input.value));
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.setAttribute('aria-expanded', 'false');
        wrapper.appendChild(trigger);
        makeCalendar(input, wrapper, trigger);
    });

    // Keep custom date pickers in sync when the start date changes.
    searchRoot.querySelectorAll('input[type="date"]').forEach((input) => {
        input.addEventListener('change', () => {
            const panel = input.closest('[data-search-panel]');
            const start = panel?.querySelector('input[name="departure_date"], input[name="checkin"], input[name="pickup_date"], input[name="date"]');
            const end = panel?.querySelector('input[name="return_date"], input[name="checkout"]');
            if (start && end && input === start) {
                end.min = start.value;
                if (end.value && end.value < start.value) {
                    end.value = '';
                    end.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
        });
    });

    searchRoot.querySelectorAll('form[data-search-panel]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const missing = [...form.querySelectorAll('input[type="date"][data-custom-required="true"]')].find((input) => !input.value);
            if (missing) {
                event.preventDefault();
                const trigger = missing.closest('.umepata-date-control')?.querySelector('.umepata-date-trigger');
                trigger?.classList.add('is-invalid');
                trigger?.setAttribute('aria-invalid', 'true');
                trigger?.focus();
            }
        }, true);
    });

    document.addEventListener('click', (event) => {
        if (!searchRoot.contains(event.target)) closePopovers();
        else if (!event.target.closest('.umepata-select, .umepata-date-control')) closePopovers();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closePopovers();
    });
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-trip-type]').forEach((button) => {
        button.addEventListener('click', () => {
            const form = button.closest('[data-search-panel]');
            const returnInput = form?.querySelector('input[name="return_date"][type="date"]');
            if (!returnInput) return;
            const required = button.dataset.tripType === 'round_trip';
            returnInput.required = false;
            returnInput.dataset.customRequired = required ? 'true' : 'false';
            returnInput.closest('.umepata-date-control')?.querySelector('.umepata-date-trigger')?.classList.remove('is-invalid');
        });
    });
});
