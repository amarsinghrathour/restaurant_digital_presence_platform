if (!window.tableleafImagePreviewInitialized) {
    window.tableleafImagePreviewInitialized = true;

    document.querySelectorAll('[data-image-preview-input]').forEach(input => {
        const form = input.closest('form');
        const group = form?.querySelector('[data-image-preview-group]');
        const image = group?.querySelector('[data-image-preview]');
        const caption = group?.querySelector('[data-image-preview-caption]');
        const selectedPreview = group?.querySelector('[data-image-preview-selected]');
        let previewUrl;

        if (!image || !caption) {
            return;
        }

        input.addEventListener('change', () => {
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
                previewUrl = undefined;
            }

            const file = input.files?.[0];
            if (!file) {
                if (selectedPreview) {
                    selectedPreview.hidden = true;
                } else {
                    image.hidden = true;
                    caption.textContent = 'Choose an image to preview it before uploading.';
                }

                return;
            }

            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                if (selectedPreview) {
                    selectedPreview.hidden = false;
                }

                image.hidden = true;
                caption.textContent = 'Choose a JPEG, PNG or WebP image.';

                return;
            }

            previewUrl = URL.createObjectURL(file);
            image.src = previewUrl;
            image.alt = `Preview of ${file.name}`;
            image.hidden = false;
            caption.textContent = `Preview: ${file.name} (${(file.size / 1024 / 1024).toFixed(2)} MB)`;

            if (selectedPreview) {
                selectedPreview.hidden = false;
            }
        });

        image.addEventListener('error', () => {
            if (previewUrl) {
                caption.textContent = 'This file could not be previewed. Choose a valid JPEG, PNG or WebP image.';
                image.hidden = true;
            }
        });
    });
}
