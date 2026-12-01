const studio = document.querySelector('[data-theme-studio]');

if (studio) {
    const form = studio.querySelector('[data-studio-form]');
    const preview = form.querySelector('[data-preview-submit]');
    const presets = JSON.parse(studio.dataset.palettes);
    const colors = form.querySelectorAll('[data-color-value]');
    const viewport = studio.querySelector('[data-preview-viewport]');
    const frame = viewport.querySelector('[data-preview-frame]');
    const controls = studio.querySelector('[data-size-controls]');
    const sizes = controls.querySelectorAll('[data-preview-size]');
    const desktopWidth = 1024;
    const desktopHeight = 680;
    let timer;

    const refresh = () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => {
            if (form.matches(':valid')) {
                form.requestSubmit(preview);
            }
        }, 420);
    };

    const syncColor = (input, picker) => {
        const preset = presets[form.elements.preset.value] ?? {};
        input.placeholder = preset[input.dataset.colorValue] ?? '';
        const selected = /^#[0-9a-f]{6}$/i.test(input.value) ? input.value : input.placeholder;
        if (/^#[0-9a-f]{6}$/i.test(selected)) {
            picker.value = selected;
        }
    };

    colors.forEach(input => {
        const picker = form.querySelector(`[data-color-picker="${input.dataset.colorValue}"]`);
        picker.hidden = false;
        picker.addEventListener('input', () => {
            input.value = picker.value;
        });
        input.addEventListener('input', () => syncColor(input, picker));
        form.elements.preset.addEventListener('change', () => syncColor(input, picker));
        syncColor(input, picker);
    });

    const fitViewport = () => {
        if (viewport.dataset.mode === 'desktop') {
            const scale = Math.min(1, viewport.clientWidth / desktopWidth);
            frame.style.width = `${desktopWidth}px`;
            frame.style.height = `${desktopHeight}px`;
            frame.style.transform = `scale(${scale})`;
            viewport.style.height = `${desktopHeight * scale}px`;
            return;
        }
        frame.style.removeProperty('width');
        frame.style.removeProperty('height');
        frame.style.removeProperty('transform');
        viewport.style.removeProperty('height');
    };

    sizes.forEach(button => {
        button.addEventListener('click', () => {
            viewport.dataset.mode = button.dataset.previewSize;
            sizes.forEach(size => size.setAttribute('aria-pressed', String(size === button)));
            fitViewport();
        });
    });
    controls.hidden = false;

    if ('ResizeObserver' in window) {
        let lastWidth = viewport.clientWidth;
        new ResizeObserver(() => {
            if (viewport.clientWidth !== lastWidth) {
                lastWidth = viewport.clientWidth;
                fitViewport();
            }
        }).observe(viewport);
    } else {
        window.addEventListener('resize', fitViewport);
    }

    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    form.addEventListener('submit', () => window.clearTimeout(timer));
    refresh();
}
