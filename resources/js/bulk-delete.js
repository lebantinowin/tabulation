export function setupBulkDelete(form) {
    const master = form.querySelector('[data-select-all]');
    const buttons = form.querySelectorAll('button[type="submit"]');
    const counter = form.querySelector('[data-selected-count]');
    // Rows use the form attribute so their individual action forms stay independent.
    const items = [...form.elements].filter(input => input.name === 'ids[]');

    function refresh() {
        const available = items.filter(item => !item.disabled);
        const selected = available.filter(item => item.checked);
        const count = selected.length;
        master.disabled = !available.length;
        master.checked = count > 0 && count === available.length;
        master.indeterminate = count > 0 && count < available.length;
        counter.textContent = count + ' selected';
        form.elements.selected_count.value = count;
        for (const button of buttons) button.disabled = !count;
        return selected.map(item => item.value);
    }

    master.addEventListener('change', () => {
        for (const item of items) item.checked = !item.disabled && master.checked;
        refresh();
    });
    for (const item of items) item.addEventListener('change', refresh);
    form.addEventListener('bulk:refresh', refresh);
    window.addEventListener('pageshow', refresh);
    refresh();

    let confirmed = false;
    form.addEventListener('submit', event => {
        if (confirmed) return;
        event.preventDefault();
        const selection = refresh();
        const submitter = event.submitter;
        if (!selection.length || !submitter) return;
        const restore = submitter.hasAttribute('data-restore');
        const { plural, singular, permanent, warning } = form.dataset;
        const verb = restore ? 'Restore' : permanent === '1' ? 'Permanently delete' : 'Delete';
        const message = restore ? 'Only the selected records will be restored from the Recycle Bin.' : warning;
        const label = selection.length === 1 ? singular : plural;
        window.confirmAction(message, () => {
            // Never submit a different selection from the one just confirmed.
            if (refresh().join(',') !== selection.join(',')) return;
            // Use the clicked button's action and HTTP method for this submission only.
            confirmed = true;
            try {
                form.requestSubmit(submitter);
            } finally {
                confirmed = false;
            }
            for (const button of buttons) button.disabled = true;
        }, { title: verb + ' ' + selection.length + ' ' + label + '?', restore });
    });
}
