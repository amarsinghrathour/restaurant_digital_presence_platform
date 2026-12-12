(() => {
    const kitchen = document.querySelector('[data-kitchen-workspace]');
    const tracking = document.querySelector('[data-guest-order-tracking]');
    const statuses = ['submitted', 'preparing', 'ready', 'served'];
    const labels = {
        submitted: 'Submitted',
        preparing: 'Preparing',
        ready: 'Ready',
        served: 'Served',
    };
    let polling = false;

    const removeReceiptActions = () => {
        document.querySelectorAll('[data-receipt-action]').forEach((action) => action.remove());
    };

    const setBadge = (element, status) => {
        if (!element) {
            return;
        }

        element.dataset.status = status;
        element.textContent = labels[status] || status.replaceAll('_', ' ');
    };

    const setNextStatus = (line, status) => {
        const form = line.querySelector('.kitchen-line-action');
        const completed = line.querySelector('.kitchen-line-complete');
        const nextStatus = statuses[statuses.indexOf(status) + 1];
        const nextLabel = {
            preparing: 'Start preparing',
            ready: 'Mark ready',
            served: 'Mark served',
        }[nextStatus];

        if (nextStatus === 'served' && kitchen.dataset.canServe !== '1') {
            if (form) {
                form.hidden = true;
            }
            if (completed) {
                completed.textContent = 'Waiting for waiter';
            } else {
                const message = document.createElement('span');
                message.className = 'kitchen-line-complete';
                message.textContent = 'Waiting for waiter';
                line.append(message);
            }

            return;
        }

        if (!nextStatus || !form) {
            if (form) {
                form.hidden = true;
            }
            if (!completed) {
                const message = document.createElement('span');
                message.className = 'kitchen-line-complete';
                message.textContent = 'Complete';
                line.append(message);
            }
            return;
        }

        form.hidden = false;
        form.querySelector('[data-next-status]').value = nextStatus;
        form.querySelector('[data-next-status-button]').textContent = nextLabel;
        completed?.remove();
    };

    const refreshKitchen = (orders) => {
        if (!Array.isArray(orders)) {
            throw new Error('Invalid kitchen queue response.');
        }

        const cards = [...kitchen.querySelectorAll('[data-kitchen-order]')];
        const byOrderId = new Map(orders.map((entry) => [String(entry.order.id), entry]));
        const currentIds = cards.map((card) => card.dataset.orderId).sort();
        const nextIds = [...byOrderId.keys()].sort();

        if (currentIds.length !== nextIds.length || currentIds.some((id, index) => id !== nextIds[index])) {
            window.location.reload();
            return;
        }

        cards.forEach((card) => {
            const entry = byOrderId.get(card.dataset.orderId);
            if (!entry || !Array.isArray(entry.lines)) {
                throw new Error('Invalid order data in kitchen queue response.');
            }

            setBadge(card.querySelector('[data-order-status]'), entry.order.status);
            const lineElements = [...card.querySelectorAll('[data-kitchen-line]')];
            const byLineId = new Map(entry.lines.map((line) => [String(line.id), line]));
            const currentLineIds = lineElements.map((line) => line.dataset.lineId).sort();
            const nextLineIds = [...byLineId.keys()].sort();

            if (currentLineIds.length !== nextLineIds.length || currentLineIds.some((id, index) => id !== nextLineIds[index])) {
                window.location.reload();
                return;
            }

            lineElements.forEach((lineElement) => {
                const line = byLineId.get(lineElement.dataset.lineId);
                setBadge(lineElement.querySelector('[data-line-status]'), line.status);
                setNextStatus(lineElement, line.status);
            });
        });
    };

    const refreshGuestTracking = (data) => {
        if (!data?.order || !Array.isArray(data.lines)) {
            throw new Error('Invalid order status response.');
        }

        const displayedOrderStatus = tracking.querySelector('[data-guest-order-status]')?.dataset.status;
        if (data.order.status === 'served' && displayedOrderStatus !== 'served') {
            window.location.reload();
            return;
        }
        setBadge(tracking.querySelector('[data-guest-order-status]'), data.order.status);
        if (tracking.dataset.paymentStatus !== data.order.payment_status
            || tracking.dataset.paymentMethod !== data.order.payment_method
            || tracking.dataset.billRequested !== (data.order.bill_requested_at ? '1' : '0')) {
            window.location.reload();
            return;
        }
        const lineElements = [...tracking.querySelectorAll('[data-tracked-line]')];
        const byLineId = new Map(data.lines.map((line) => [String(line.id), line]));

        if (lineElements.length !== byLineId.size || lineElements.some((line) => !byLineId.has(line.dataset.lineId))) {
            window.location.reload();
            return;
        }

        lineElements.forEach((lineElement) => {
            const line = byLineId.get(lineElement.dataset.lineId);
            setBadge(lineElement.querySelector('[data-line-status]'), line.status);
            lineElement.querySelectorAll('[data-status-step]').forEach((step) => {
                const stepIndex = statuses.indexOf(step.dataset.statusStep);
                const currentIndex = statuses.indexOf(line.status);
                step.classList.toggle('is-complete', stepIndex < currentIndex);
                if (step.dataset.statusStep === line.status) {
                    step.setAttribute('aria-current', 'step');
                } else {
                    step.removeAttribute('aria-current');
                }
            });
        });
    };

    const poll = async () => {
        const root = kitchen || tracking;
        const url = root?.dataset.pollUrl || root?.dataset.statusUrl;
        if (!url || polling || document.visibilityState === 'hidden') {
            return;
        }

        polling = true;
        try {
            const response = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                if (kitchen && [403, 404].includes(response.status)) {
                    removeReceiptActions();
                }
                throw new Error(`Status request failed (${response.status}).`);
            }

            const payload = await response.json();
            if (kitchen) {
                if (payload.receipts_enabled === false) {
                    removeReceiptActions();
                }
                refreshKitchen(payload.data);
                const updated = kitchen.querySelector('[data-kitchen-updated]');
                if (updated) {
                    updated.textContent = new Intl.DateTimeFormat(document.documentElement.lang || 'en', {
                        hour: 'numeric', minute: '2-digit', second: '2-digit',
                    }).format(new Date());
                }
                kitchen.querySelector('[data-kitchen-live-message]').textContent = 'Live queue · connected';
            } else if (tracking) {
                refreshGuestTracking(payload.data);
                tracking.querySelector('[data-guest-order-live]').textContent = 'Item statuses refresh automatically every 5 seconds.';
            }
        } catch {
            const status = kitchen?.querySelector('[data-kitchen-live-message]') || tracking?.querySelector('[data-guest-order-live]');
            if (status) {
                status.textContent = 'Live updates paused. Reconnecting shortly.';
            }
        } finally {
            polling = false;
        }
    };

    if (!kitchen && !tracking) {
        return;
    }

    poll();
    window.setInterval(poll, 5000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            poll();
        }
    });
})();
