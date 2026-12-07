document.addEventListener('error', (event) => {
    const image = event.target;

    if (!(image instanceof HTMLImageElement) || ! image.hasAttribute('data-demo-fallback-image')) {
        return;
    }

    image.parentElement?.classList.add('demo-image-fallback');
    image.remove();
}, true);
