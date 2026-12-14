document.querySelectorAll('[data-barcode]').forEach((field) => {
    field.addEventListener('change', () => {
        field.value = field.value.trim();
    });
});

document.querySelectorAll('[data-date-range]').forEach((form) => {
    const start = form.elements.starts_on;
    const end = form.elements.ends_on;
    const updateEnd = () => {
        end.min = start.value;
        if (end.value && end.value < start.value) {
            end.value = start.value;
        }
    };
    start.addEventListener('change', updateEnd);
    updateEnd();
});

document.querySelector('[data-copy-link]')?.addEventListener('click', async () => {
    const field = document.querySelector('#share-link');
    const status = document.querySelector('[data-copy-status]');
    field.select();
    try {
        await navigator.clipboard.writeText(field.value);
        status.textContent = status.dataset.copied;
    } catch {
        status.textContent = status.dataset.copyFallback;
    }
});
