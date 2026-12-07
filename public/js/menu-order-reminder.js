(() => {
    const dialog = document.querySelector('[data-order-dialog]');
    const openButtons = [...document.querySelectorAll('[data-order-open]')];
    const lists = [...document.querySelectorAll('[data-order-list]')];
    const counts = [...document.querySelectorAll('[data-order-count]')];
    const emptyStates = [...document.querySelectorAll('[data-order-empty]')];
    const summaries = [...document.querySelectorAll('[data-order-summary]')];
    const mobileTrigger = document.querySelector('[data-order-trigger]');
    const storageKey = document.body.dataset.orderKey;

    if (!dialog || openButtons.length === 0 || lists.length === 0 || counts.length === 0 || storageKey === undefined) {
        return;
    }

    let order = {};

    try {
        const stored = JSON.parse(window.localStorage.getItem(storageKey) || '{}');

        if (stored && typeof stored === 'object' && !Array.isArray(stored)) {
            order = stored;
        }
    } catch {
        order = {};
    }

    const save = () => {
        try {
            window.localStorage.setItem(storageKey, JSON.stringify(order));
        } catch {
            // The reminder still works in memory when browser storage is unavailable.
        }
    };

    const render = () => {
        const entries = Object.entries(order).filter(([, item]) => item && Number.isInteger(item.quantity) && item.quantity > 0);
        const total = entries.reduce((sum, [, item]) => sum + item.quantity, 0);

        lists.forEach((list) => list.replaceChildren());
        counts.forEach((count) => { count.textContent = String(total); });
        openButtons.forEach((openButton) => openButton.setAttribute('aria-label', `My Order, ${total} ${total === 1 ? 'dish' : 'dishes'}`));
        if (mobileTrigger) {
            mobileTrigger.hidden = total === 0;
        }

        for (const [id, item] of entries) {
            const row = document.createElement('li');
            const name = document.createElement('span');
            const remove = document.createElement('button');

            name.className = 'order-reminder-item-name';
            name.textContent = `${item.name} × ${item.quantity}`;
            remove.className = 'order-reminder-item-remove';
            remove.type = 'button';
            remove.dataset.orderRemove = id;
            remove.textContent = 'Remove';
            row.append(name, remove);
            lists.forEach((list) => list.append(row.cloneNode(true)));
        }

        emptyStates.forEach((emptyState) => { emptyState.hidden = entries.length > 0; });
        lists.forEach((list) => { list.hidden = entries.length === 0; });
        summaries.forEach((summary) => { summary.textContent = `${total} ${total === 1 ? 'dish' : 'dishes'} in your reminder`; });
    };

    document.querySelectorAll('[data-order-add]').forEach((button) => {
        button.hidden = false;

        button.addEventListener('click', () => {
            const id = button.dataset.orderId;
            const dish = button.closest('[data-dish]');
            const name = button.dataset.orderName;

            if (!id || !dish || !name) {
                return;
            }

            const item = order[id] || { name, quantity: 0 };
            order[id] = { name, quantity: item.quantity + 1 };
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
        save();
        render();
    }));
    lists.forEach((list) => list.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-order-remove]');

        if (!remove) {
            return;
        }

        delete order[remove.dataset.orderRemove];
        save();
        render();

        const nextRemoveButton = list.querySelector('[data-order-remove]');

        if (nextRemoveButton) {
            nextRemoveButton.focus();
        } else {
            if (list.closest('dialog')) {
                dialog.querySelector('[data-order-close]')?.focus();
            } else {
                openButtons.find((openButton) => openButton.getClientRects().length > 0)?.focus();
            }
        }
    }));

    render();
})();
