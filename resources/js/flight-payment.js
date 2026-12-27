// Flight checkout payment: Stripe's card form (loaded from Stripe itself) and the call that finishes the booking.
// Card numbers are typed into Stripe's own fields, so they never pass through Umepata's website or server.
// It only runs on the review page when card payment is switched on ([data-ck-pay]).
(function () {
    'use strict';

    const root = document.querySelector('[data-ck-pay]');
    if (!root) {
        return;
    }

    const payUrl = root.dataset.payUrl;
    const message = root.querySelector('[data-pay-message]');
    const messageText = root.querySelector('[data-pay-text]');
    const submit = root.querySelector('[data-pay-submit]');
    const retry = root.querySelector('[data-pay-retry]');
    const csrf = document.querySelector('meta[name="csrf-token"]');
    let busy = false;
    let paymentId = '';

    const showMessage = (text, tone) => {
        if (!message) {
            return;
        }
        messageText.textContent = text;
        message.classList.remove('is-error', 'is-warn', 'is-info');
        message.classList.add(tone || 'is-error');
        message.hidden = false;
        message.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    };
    const clearMessage = () => {
        if (message) {
            message.hidden = true;
        }
    };
    const setBusy = (button, on) => {
        busy = on;
        if (!button) {
            return;
        }
        button.classList.toggle('is-busy', on);
        button.setAttribute('aria-busy', on ? 'true' : 'false');
        button.textContent = on ? (button.dataset.busyLabel || 'Please wait…') : (button.dataset.label || button.textContent);
        button.disabled = on;
    };

    /* ---- Tell our server the card is good, and let it finish the booking with the airline ---- */
    const finish = async (button) => {
        setBusy(button, true);
        let reply = null;
        try {
            const response = await fetch(payUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf ? csrf.content : '',
                },
                body: JSON.stringify({ payment_intent: paymentId }),
            });
            reply = await response.json().catch(() => null);
        } catch (error) {
            reply = null;
        }

        if (reply && reply.status === 'booked' && reply.redirect) {
            window.location.assign(reply.redirect);
            return;
        }

        // Whatever happened, the card has already been accepted once we get here with a payment id. Never ask again.
        const accepted = paymentId !== '' || root.dataset.payMode === 'retry';
        if (!reply) {
            showMessage(accepted
                ? 'We could not reach the website just now. Your card payment is accepted. Please do not pay again. Check your connection and press the button to try again.'
                : 'We could not reach the website. Please check your connection and try again.', 'is-warn');
            setBusy(button, false);
            return;
        }
        if (reply.status === 'failed' || reply.status === 'expired' || reply.status === 'unavailable') {
            // Nothing more to try on this page. Reload so the page shows the reference and the call/email options.
            showMessage(reply.message, 'is-error');
            setTimeout(() => window.location.reload(), 2500);
            return;
        }
        if (reply.status === 'unpaid') {
            // Stripe does not see a good payment: let the traveller try the card again.
            paymentId = '';
            showMessage(reply.message, 'is-error');
            setBusy(button, false);
            return;
        }
        showMessage(reply.message || 'Please try again.', 'is-warn');
        setBusy(button, false);
        if (button === submit && submit) {
            // The card was accepted: from now on the button only finishes the booking, it never asks for a card again.
            submit.dataset.label = 'Finish my booking';
            submit.textContent = 'Finish my booking';
            submit.dataset.busyLabel = 'Finishing your booking…';
            // The countdown must no longer lock this button: the traveller has already paid.
            submit.removeAttribute('data-ck-submit');
            root.querySelectorAll('.ck-pay-form .ck-field').forEach((field) => { field.hidden = true; });
            root.dataset.payMode = 'retry';
        }
    };

    if (retry) {
        retry.addEventListener('click', () => {
            if (!busy) {
                clearMessage();
                finish(retry);
            }
        });
    }
    if (!submit) {
        return;
    }

    /* ---- Stripe's card form ---- */
    const mount = root.querySelector('[data-pay-card]');
    const loadStripe = () => new Promise((resolve, reject) => {
        if (window.Stripe) {
            resolve(window.Stripe);
            return;
        }
        const script = document.createElement('script');
        script.src = 'https://js.stripe.com/v3/';
        script.async = true;
        script.onload = () => (window.Stripe ? resolve(window.Stripe) : reject(new Error('Stripe did not start')));
        script.onerror = () => reject(new Error('Stripe could not be loaded'));
        document.head.appendChild(script);
    });

    let stripe = null;
    let card = null;
    let cardComplete = false;

    loadStripe().then((Stripe) => {
        stripe = Stripe(root.dataset.payKey);
        card = stripe.elements().create('card', {
            style: {
                base: { color: '#17201b', fontFamily: 'Inter, system-ui, sans-serif', fontSize: '16px', '::placeholder': { color: '#a5a89f' } },
                invalid: { color: '#b42318' },
            },
        });
        const loading = root.querySelector('[data-pay-loading]');
        if (loading) {
            loading.remove();
        }
        card.mount(mount);
        card.on('change', (event) => {
            cardComplete = event.complete;
            submit.disabled = busy || !cardComplete;
            if (event.error) {
                showMessage(event.error.message, 'is-error');
            } else {
                clearMessage();
            }
        });
    }).catch(() => {
        showMessage('The secure card form could not be loaded. Please check your connection and reload the page, or call or email our team to pay another way.', 'is-error');
    });

    submit.addEventListener('click', async () => {
        if (busy) {
            return;
        }
        clearMessage();

        // The card was already accepted earlier on this page: only finish the booking.
        if (root.dataset.payMode === 'retry') {
            finish(submit);
            return;
        }
        if (!stripe || !card || !cardComplete) {
            showMessage('Please fill in your card details first.', 'is-error');
            return;
        }

        setBusy(submit, true);
        const name = root.querySelector('[data-pay-name]');
        // Stripe talks to the bank (and shows its 3-D Secure check if the bank asks for one). The card number goes to Stripe only.
        const result = await stripe.confirmCardPayment(root.dataset.paySecret, {
            payment_method: { card, billing_details: { name: name && name.value.trim() ? name.value.trim() : undefined } },
        });

        if (result.error) {
            showMessage(result.error.message || 'The card payment did not go through. Please try again.', 'is-error');
            setBusy(submit, false);
            submit.disabled = !cardComplete;
            return;
        }

        const intent = result.paymentIntent;
        // "requires_capture" is a card payment that is approved and held: Nuitee takes the money when the ticket is issued.
        if (intent && (intent.status === 'succeeded' || intent.status === 'requires_capture')) {
            paymentId = intent.id;
            finish(submit);
            return;
        }

        showMessage(intent && intent.status === 'processing'
            ? 'Your bank is still processing the payment. Please do not pay again. Call or email our team if this does not clear in a few minutes.'
            : 'The card payment was not completed. Please try again or use another card.', 'is-warn');
        setBusy(submit, false);
        submit.disabled = !cardComplete;
    });
})();
