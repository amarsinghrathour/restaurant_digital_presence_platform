(() => {
    const dialog = document.querySelector('[data-order-dialog]');
    const openButton = document.querySelector('[data-order-open]');
    const list = document.querySelector('[data-order-list]');
    const count = document.querySelector('[data-order-count]');
    const emptyState = document.querySelector('[data-order-empty]');
    const summary = document.querySelector('[data-order-summary]');
    const storageKey = document.body.dataset.orderKey;

    if (!dialog || !openButton || !list || !count || !storageKey) {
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

        list.replaceChildren();
        count.textContent = String(total);
        openButton.setAttribute('aria-label', `My Order, ${total} ${total === 1 ? 'dish' : 'dishes'}`);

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
            list.append(row);
        }

        emptyState.hidden = entries.length > 0;
        list.hidden = entries.length === 0;
        summary.textContent = `${total} ${total === 1 ? 'dish' : 'dishes'} in your reminder`;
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
            openButton.focus();
        });
    });

    openButton.hidden = false;
    openButton.addEventListener('click', () => dialog.showModal());
    dialog.querySelector('[data-order-close]')?.addEventListener('click', () => dialog.close());
    dialog.querySelector('[data-order-clear]')?.addEventListener('click', () => {
        order = {};
        save();
        render();
    });
    list.addEventListener('click', (event) => {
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
            dialog.querySelector('[data-order-close]')?.focus();
        }
    });

    render();
})();
