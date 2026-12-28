// In all-pages mode the set contains exclusions. Otherwise it contains selected IDs.
function paginatedSelection(form, items, version) {
    const total = Number(version.dataset.total);
    const filter = form.elements.filter_event_id?.value || '';
    const key = ['bulk', version.dataset.user, form.action, filter].join(':');
    let all = false;
    let ids = new Set();

    // Transfer the selection only when following pagination, never on a fresh visit.
    try {
        const saved = JSON.parse(sessionStorage.getItem(key));
        sessionStorage.removeItem(key);
        if (saved?.url === location.href && saved.version === version.value) {
            all = saved.all;
            ids = new Set(saved.ids);
        }
    } catch { /* Selection on the current screen still works without browser storage. */ }

    document.addEventListener('click', event => {
        const link = event.target.closest('[data-pagination] a');
        if (!link || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        try {
            sessionStorage.setItem(key, JSON.stringify({
                url: link.href, version: version.value, all, ids: [...ids],
            }));
        } catch { /* Never prevent navigation when storage is unavailable. */ }
    });

    for (const item of items) {
        // The form posts one JSON field, independent of PHP's form input count limit.
        item.removeAttribute('name');
        item.addEventListener('change', () => {
            const id = Number(item.value);
            if (item.checked !== all) ids.add(id);
            else ids.delete(id);
        });
    }

    return {
        total,
        selectAll(checked) {
            all = checked;
            ids.clear();
        },
        refresh() {
            for (const item of items) item.checked = !item.disabled && (all !== ids.has(Number(item.value)));
            const mode = all ? 'all' : 'individual';
            const selection = JSON.stringify([...ids]);
            form.elements.selection_mode.value = mode;
            form.elements.selection_ids.value = selection;
            return { count: all ? total - ids.size : ids.size, key: mode + selection };
        },
    };
}

export function setupBulkDelete(form) {
    const master = form.querySelector('[data-select-all]');
    const buttons = form.querySelectorAll('button[type="submit"]');
    const counter = form.querySelector('[data-selected-count]');
    // Rows use the form attribute so their individual action forms stay independent.
    const items = [...form.elements].filter(input => input.name === 'ids[]');
    const version = form.elements.selection_version;
    const paged = version && paginatedSelection(form, items, version);

    function refresh() {
        const available = items.filter(item => !item.disabled);
        const total = paged ? paged.total : available.length;
        const selected = available.filter(item => item.checked).map(item => item.value);
        const selection = paged ? paged.refresh() : { count: selected.length, key: selected.join(',') };
        const { count } = selection;
        master.disabled = !total;
        master.checked = count > 0 && count === total;
        master.indeterminate = count > 0 && count < total;
        counter.textContent = count + ' selected';
        form.elements.selected_count.value = count;
        for (const button of buttons) button.disabled = !count;
        return selection;
    }

    master.addEventListener('change', () => {
        if (paged) paged.selectAll(master.checked);
        else for (const item of items) item.checked = !item.disabled && master.checked;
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
        if (!selection.count || !submitter) return;
        const restore = submitter.hasAttribute('data-restore');
        const { plural, singular, permanent, warning } = form.dataset;
        const verb = restore ? 'Restore' : permanent === '1' ? 'Permanently delete' : 'Delete';
        const message = restore ? 'Only the selected records will be restored from the Recycle Bin.' : warning;
        const label = selection.count === 1 ? singular : plural;
        const scope = paged ? ' across all pages' : '';
        window.confirmAction(message, () => {
            // Never submit a different selection from the one just confirmed.
            if (refresh().key !== selection.key) return;
            // Use the clicked button's action and HTTP method for this submission only.
            confirmed = true;
            try {
                form.requestSubmit(submitter);
            } finally {
                confirmed = false;
            }
            for (const button of buttons) button.disabled = true;
        }, { title: verb + ' ' + selection.count + ' ' + label + scope + '?', restore });
    });
}
