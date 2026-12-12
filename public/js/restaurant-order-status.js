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

    const getLineCounts = (line) => {
        const quantity = Number(line.quantity) || 0;
        const fallback = Object.fromEntries(statuses.map((status) => [status, status === line.status ? quantity : 0]));

        return Object.fromEntries(statuses.map((status) => [
            status,
            line[`${status}_quantity`] !== undefined && line[`${status}_quantity`] !== null
                && Number.isInteger(Number(line[`${status}_quantity`]))
                ? Number(line[`${status}_quantity`])
                : fallback[status],
        ]));
    };

    const updateCountLabels = (root, counts) => {
        root.querySelectorAll('[data-stage-count]').forEach((element) => {
            element.textContent = String(counts[element.dataset.stageCount] || 0);
        });
    };

    const updateKitchenLine = (element, line) => {
        const counts = getLineCounts(line);
        const quantity = Number(line.quantity) || 0;
        const quantityLabel = element.querySelector('[data-line-quantity]');
        if (quantityLabel) {
            quantityLabel.textContent = `${quantity}×`;
        }
        setBadge(element.querySelector('[data-line-status]'), line.status);
        updateCountLabels(element, counts);

        element.querySelectorAll('[data-stage-action]').forEach((form) => {
            const source = form.dataset.stageAction;
            const count = counts[source] || 0;
            const input = form.querySelector('[data-stage-quantity]');
            form.hidden = count === 0;
            if (input) {
                input.max = String(Math.max(1, count));
                input.value = String(Math.min(Math.max(1, Number(input.value) || 1), Math.max(1, count)));
            }
            const target = form.querySelector('[data-next-status]')?.value;
            const targetLabel = labels[target] || target;
            const button = form.querySelector('[data-next-status-button]');
            if (button) {
                button.textContent = `Move ${input?.value || 1} to ${targetLabel}`;
            }
        });

        const waiterMessage = element.querySelector('[data-waiting-for-waiter]');
        if (waiterMessage) {
            waiterMessage.hidden = kitchen.dataset.canServe === '1' || counts.ready === 0;
        }
        const completeMessage = element.querySelector('.kitchen-line-complete:not([data-waiting-for-waiter])');
        if (completeMessage) {
            completeMessage.hidden = counts.served !== quantity || quantity === 0;
        }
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
                updateKitchenLine(lineElement, line);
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
            const counts = getLineCounts(line);
            setBadge(lineElement.querySelector('[data-line-status]'), line.status);
            updateCountLabels(lineElement, counts);
            const quantity = Number(line.quantity) || 0;
            const readiness = lineElement.querySelector('[data-line-readiness]');
            if (readiness) {
                readiness.textContent = counts.served === quantity
                    ? `All ${quantity} served`
                    : `${counts.ready}/${quantity} ready · ${counts.served} served`;
            }
            const name = lineElement.querySelector('[data-line-name]');
            if (name) {
                const variant = line.variant_name ? ` · ${line.variant_name}` : '';
                name.textContent = `${quantity} × ${line.name}${variant}`;
            }
            lineElement.querySelectorAll('[data-status-step]').forEach((step) => {
                const stage = step.dataset.statusStep;
                step.classList.toggle('is-complete', counts[stage] === 0 && stage !== line.status);
                step.classList.toggle('is-current', counts[stage] > 0);
                if (stage === line.status) {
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

    document.addEventListener('input', (event) => {
        const input = event.target.closest('[data-stage-quantity]');
        if (!input) {
            return;
        }

        const target = input.form?.querySelector('[data-next-status]')?.value;
        const button = input.form?.querySelector('[data-next-status-button]');
        if (button) {
            button.textContent = `Move ${input.value || 1} to ${labels[target] || target}`;
        }
    });

    poll();
    window.setInterval(poll, 5000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            poll();
        }
    });
})();
