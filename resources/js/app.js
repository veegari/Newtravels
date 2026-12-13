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
