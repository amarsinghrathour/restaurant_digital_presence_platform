(() => {
    const sidebar = document.querySelector('[data-workspace-sidebar]');
    const toggle = sidebar?.querySelector('[data-workspace-sidebar-toggle]');
    const shell = sidebar?.closest('.workspace-dashboard-shell, .workspace-page');

    if (!sidebar || !toggle || !shell) {
        return;
    }

    const storageKey = 'tableleaf.restaurant-sidebar.collapsed';

    const update = (isCollapsed) => {
        shell.classList.toggle('workspace-sidebar-is-collapsed', isCollapsed);
        toggle.setAttribute('aria-expanded', String(!isCollapsed));
        toggle.setAttribute('aria-label', isCollapsed ? 'Expand sidebar' : 'Collapse sidebar');
        toggle.title = isCollapsed ? 'Expand sidebar' : 'Collapse sidebar';
        toggle.querySelector('[aria-hidden="true"]').textContent = isCollapsed ? '›' : '‹';
    };

    try {
        update(window.localStorage.getItem(storageKey) === 'true');
    } catch {
        update(false);
    }

    toggle.addEventListener('click', () => {
        const isCollapsed = !shell.classList.contains('workspace-sidebar-is-collapsed');

        update(isCollapsed);

        try {
            window.localStorage.setItem(storageKey, String(isCollapsed));
        } catch {
            // Keep the current page state if browser storage is unavailable.
        }
    });
})();
