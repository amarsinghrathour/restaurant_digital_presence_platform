(() => {
    const dialog = document.querySelector('[data-order-dialog]');
    const openButtons = [...document.querySelectorAll('[data-order-open]')];
    const lists = [...document.querySelectorAll('[data-order-list]')];
    const counts = [...document.querySelectorAll('[data-order-count]')];
    const emptyStates = [...document.querySelectorAll('[data-order-empty]')];
    const summaries = [...document.querySelectorAll('[data-order-summary]')];
    const mobileTrigger = document.querySelector('[data-order-trigger]');
    const guestOrderForm = document.querySelector('[data-guest-order-form]');
    const hiddenInputs = guestOrderForm?.querySelector('[data-order-inputs]');
    const feedback = guestOrderForm?.querySelector('[data-order-feedback]');
    const submitButton = guestOrderForm?.querySelector('[data-order-submit]');
    const storageKey = guestOrderForm?.dataset.orderStorageKey || document.body.dataset.orderKey;

    if (!dialog || openButtons.length === 0 || lists.length === 0 || counts.length === 0 || storageKey === undefined) {
        return;
    }

    const isGuestOrder = Boolean(guestOrderForm && hiddenInputs && submitButton);
    let order = {};

    try {
        const stored = JSON.parse(window.localStorage.getItem(storageKey) || '{}');

        if (stored && typeof stored === 'object' && !Array.isArray(stored)) {
            order = Object.fromEntries(Object.entries(stored).filter(([, item]) => item && Number.isInteger(item.quantity) && item.quantity > 0 && item.quantity <= 10));
        }
    } catch {
        order = {};
    }

    const showFeedback = (message) => {
        if (!feedback) {
            return;
        }

        feedback.textContent = message;
        feedback.hidden = message === '';
    };

    const save = () => {
        try {
            window.localStorage.setItem(storageKey, JSON.stringify(order));
        } catch {
            // Keep the cart usable for this visit when browser storage is unavailable.
        }
    };

    const formatMoney = (minor, currency) => {
        try {
            return new Intl.NumberFormat(document.documentElement.lang || 'en-IN', {
                style: 'currency',
                currency: currency || 'INR',
            }).format(minor / 100);
        } catch {
            return `${currency || 'INR'} ${(minor / 100).toFixed(2)}`;
        }
    };

    if (isGuestOrder) {
        Object.entries(order).forEach(([key, item]) => {
            const [dishId] = key.split(':', 1);
            const button = [...document.querySelectorAll('[data-order-add]')].find((candidate) => candidate.dataset.orderId === (item.publicId || dishId));
            const variants = [...(button?.closest('[data-dish]')?.querySelectorAll('[data-order-variant] option') || [])];
            const variant = variants.find((option) => option.value === (item.variantId || ''));

            if (button && (!item.variantId || variant)) {
                item.priceMinor = Number(variant?.dataset.priceMinor || button.dataset.orderPriceMinor || 0);
                item.currency = button.dataset.orderCurrency || 'INR';
                item.priceFresh = true;
            } else {
                item.priceFresh = false;
            }
        });
    }

    const makeElement = (tag, className, text) => {
        const element = document.createElement(tag);
        if (className) {
            element.className = className;
        }
        if (text !== undefined) {
            element.textContent = text;
        }
        return element;
    };

    const createRow = (key, item) => {
        const row = makeElement('li', 'order-reminder-item');
        const copy = makeElement('div', 'order-reminder-item-copy');
        const name = makeElement('span', 'order-reminder-item-name', item.name);
        copy.append(name);

        if (isGuestOrder) {
            const quantityControls = makeElement('div', 'guest-order-quantity');
            const decrease = makeElement('button', 'guest-order-quantity-button', '−');
            const quantity = makeElement('span', 'guest-order-quantity-value', String(item.quantity));
            const increase = makeElement('button', 'guest-order-quantity-button', '+');
            decrease.type = 'button';
            decrease.dataset.orderDecrease = key;
            decrease.setAttribute('aria-label', `Remove one ${item.name}`);
            increase.type = 'button';
            increase.dataset.orderIncrease = key;
            increase.setAttribute('aria-label', `Add one ${item.name}`);
            quantityControls.append(decrease, quantity, increase);

            const amount = makeElement('span', 'guest-order-line-total', item.priceFresh ? formatMoney(item.priceMinor * item.quantity, item.currency) : 'Price confirmed when sent');
            row.append(copy, quantityControls, amount);
        } else {
            name.textContent = `${item.name} × ${item.quantity}`;
            const remove = makeElement('button', 'order-reminder-item-remove', 'Remove');
            remove.type = 'button';
            remove.dataset.orderRemove = key;
            row.append(copy, remove);
        }

        return row;
    };

    const syncOrderInputs = (entries) => {
        if (!hiddenInputs) {
            return;
        }

        hiddenInputs.replaceChildren();
        entries.forEach(([key, item], index) => {
            const [dishId] = key.split(':', 1);
            const fields = {
                [`items[${index}][public_id]`]: item.publicId || dishId,
                [`items[${index}][quantity]`]: String(item.quantity),
            };

            if (item.variantId) {
                fields[`items[${index}][variant_id]`] = item.variantId;
            }

            Object.entries(fields).forEach(([name, value]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                hiddenInputs.append(input);
            });
        });
    };

    const render = () => {
        const entries = Object.entries(order).filter(([, item]) => item && Number.isInteger(item.quantity) && item.quantity > 0 && item.quantity <= 10);
        const total = entries.reduce((sum, [, item]) => sum + item.quantity, 0);
        const totalMinor = entries.reduce((sum, [, item]) => sum + ((item.priceFresh && Number.isInteger(item.priceMinor) ? item.priceMinor : 0) * item.quantity), 0);
        const haveCurrentPrices = entries.every(([, item]) => item.priceFresh);

        lists.forEach((list) => list.replaceChildren());
        counts.forEach((count) => { count.textContent = String(total); });
        openButtons.forEach((openButton) => openButton.setAttribute('aria-label', `${isGuestOrder ? 'Review order' : 'My Order'}, ${total} ${total === 1 ? 'dish' : 'dishes'}`));
        if (mobileTrigger) {
            mobileTrigger.hidden = total === 0;
        }

        for (const [key, item] of entries) {
            const row = createRow(key, item);
            lists.forEach((list) => list.append(row.cloneNode(true)));
        }

        emptyStates.forEach((emptyState) => { emptyState.hidden = entries.length > 0; });
        lists.forEach((list) => { list.hidden = entries.length === 0; });
        summaries.forEach((summary) => {
            summary.textContent = isGuestOrder
                ? (total === 0
                    ? 'Add dishes to build your order'
                    : `${total} ${total === 1 ? 'item' : 'items'} · ${haveCurrentPrices ? `estimated ${formatMoney(totalMinor, entries[0]?.[1]?.currency || 'INR')}` : 'prices confirmed when sent'}`)
                : `${total} ${total === 1 ? 'dish' : 'dishes'} in your reminder`;
        });
        syncOrderInputs(entries);
        if (submitButton) {
            submitButton.disabled = total === 0;
        }
    };

    document.querySelectorAll('[data-order-add]').forEach((button) => {
        button.hidden = false;

        button.addEventListener('click', () => {
            const id = button.dataset.orderId;
            const dish = button.closest('[data-dish]');
            const name = button.dataset.orderName;
            const variantSelect = dish?.querySelector('[data-order-variant]');
            const variantOption = variantSelect?.selectedOptions[0];

            if (!id || !dish || !name) {
                return;
            }

            if (isGuestOrder && variantSelect && !variantSelect.value) {
                showFeedback('Choose a serving before adding this dish.');
                variantSelect.focus();
                variantSelect.reportValidity();
                return;
            }

            const variantId = variantSelect?.value || '';
            const key = `${id}:${variantId}`;
            const itemName = variantOption?.dataset.variantName ? `${name} · ${variantOption.dataset.variantName}` : name;
            const current = order[key] || {
                publicId: id,
                variantId: variantId || null,
                name: itemName,
                priceMinor: Number(variantOption?.dataset.priceMinor || button.dataset.orderPriceMinor || 0),
                currency: button.dataset.orderCurrency || 'INR',
                priceFresh: true,
                quantity: 0,
            };

            if (current.quantity >= 10) {
                showFeedback('You can add up to 10 of the same item.');
                return;
            }

            order[key] = { ...current, quantity: current.quantity + 1 };
            showFeedback('');
            save();
            render();
            openButtons.find((openButton) => openButton.getClientRects().length > 0)?.focus();
        });
    });

    openButtons.forEach((openButton) => {
        openButton.hidden = false;
        openButton.addEventListener('click', () => dialog.showModal());
    });
    dialog.querySelector('[data-order-close]')?.addEventListener('click', () => dialog.close());
    document.querySelectorAll('[data-order-clear]').forEach((clearButton) => clearButton.addEventListener('click', () => {
        order = {};
        showFeedback('');
        save();
        render();
    }));
    lists.forEach((list) => list.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-order-remove]');
        const decrease = event.target.closest('[data-order-decrease]');
        const increase = event.target.closest('[data-order-increase]');
        const key = remove?.dataset.orderRemove || decrease?.dataset.orderDecrease || increase?.dataset.orderIncrease;

        if (!key || !order[key]) {
            return;
        }

        if (remove || decrease && order[key].quantity <= 1) {
            delete order[key];
        } else if (decrease) {
            order[key].quantity -= 1;
        } else if (increase && order[key].quantity < 10) {
            order[key].quantity += 1;
        } else if (increase) {
            showFeedback('You can add up to 10 of the same item.');
            return;
        }

        save();
        render();
        const nextControl = [...list.querySelectorAll('[data-order-remove], [data-order-decrease], [data-order-increase]')]
            .find((control) => control.dataset.orderRemove === key
                || control.dataset.orderDecrease === key
                || control.dataset.orderIncrease === key)
            || list.querySelector('[data-order-remove], [data-order-decrease], [data-order-increase]');
        if (nextControl) {
            nextControl.focus();
        } else if (list.closest('dialog')) {
            dialog.querySelector('[data-order-close]')?.focus();
        }
    }));

    guestOrderForm?.addEventListener('submit', (event) => {
        if (Object.keys(order).length === 0) {
            event.preventDefault();
            showFeedback('Add at least one dish before placing your order.');
            return;
        }

        showFeedback('Your order is being sent. Please do not close this page.');
        submitButton.disabled = true;
    });

    render();
    if (guestOrderForm?.dataset.orderError === 'true') {
        dialog.showModal();
    }
})();
