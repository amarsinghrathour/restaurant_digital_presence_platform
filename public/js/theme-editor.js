const editor = document.querySelector('[data-theme-editor]');
if (editor) {
    const presets = JSON.parse(editor.dataset.presets);
    const preview = editor.querySelector('[data-preview]');
    const render = () => {
        const preset = presets[editor.elements.preset.value];
        const custom = editor.elements.accent.value;
        preview.style.backgroundColor = preset.background;
        preview.style.color = preset.text;
        preview.querySelector('strong').style.color = /^#[\da-f]{6}$/i.test(custom) ? custom : preset.accent;
        preview.querySelector('[data-preview-items]').style.gridTemplateColumns =
            editor.elements.layout.value === 'grid' ? 'repeat(auto-fit, minmax(min(100%, 10rem), 1fr))' : '1fr';
    };
    editor.addEventListener('input', render);
    render();
}
