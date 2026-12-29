const root = document.getElementById('score-import');
const get = id => document.getElementById(id);
const sheet = JSON.parse(get('import-data').textContent);
const verify = get('verify-import'), replace = get('replace-drafts'), save = get('save-import');
let entries = [], source = '', changed = [], busy = false;
let proposed = new Map(), reviewed = null;
const complete = get('complete-review'), reviewButton = get('review-complete');
const finalize = get('finalize-import'), authorize = get('confirm-complete');

function message(text, error = false) {
    const target = get('import-message');
    target.classList.toggle('error', error);
    target.textContent = text;
    target.hidden = !text;
    if (error) target.scrollIntoView({ block: 'nearest' });
}

function setBusy(state) {
    busy = state;
    root.querySelectorAll('button, select, input:not([data-locked])').forEach(el => el.disabled = busy);
    if (!state) validate();
}

function spreadsheet(options) {
    return new Promise((resolve, reject) => {
        const worker = new Worker(new URL('./spreadsheet-worker.js', import.meta.url), { type: 'module' });
        const timeout = setTimeout(() => stop('This workbook took too long to read. Export a smaller CSV.'), 30000);
        function stop(error, result) {
            clearTimeout(timeout);
            worker.terminate();
            if (error) reject(new Error(error));
            else resolve(result);
        }
        worker.onmessage = ({ data }) => stop(data.error, data.result);
        worker.onerror = () => stop('Could not load the spreadsheet reader. Reload and try again.');
        worker.postMessage({ sheet, ...options });
    });
}

root.querySelectorAll('[data-format]').forEach(button => button.addEventListener('click', async () => {
    setBusy(true);
    try {
        const format = button.dataset.format;
        const result = await spreadsheet({ format });
        const url = URL.createObjectURL(new Blob([result]));
        const a = document.createElement('a');
        a.href = url;
        a.download = 'scores-' + sheet.code + '.' + format;
        a.click();
        setTimeout(() => URL.revokeObjectURL(url), 30000);
    } catch (error) {
        message(error.message, true);
    } finally {
        setBusy(false);
    }
}));

function validate() {
    changed = [];
    let errors = 0, replacements = 0, blanks = 0;
    for (const { row, column, input, status, saved, unsure } of entries) {
        const value = input.value.trim();
        let label, invalid = false;
        if (saved?.locked) {
            label = 'Locked · skipped';
        } else if (value === '') {
            label = 'Blank · skipped';
            blanks++;
        } else if (!/^\d+(?:\.\d{1,2})?$/.test(value) || Number(value) > column.max) {
            label = 'Enter 0–' + column.max + ' (up to 2 decimals)';
            invalid = true;
            errors++;
        } else if (saved && Number(saved.value) === Number(value)) {
            label = 'Unchanged';
        } else {
            if (saved) replacements++;
            label = saved ? 'Replace draft' : 'New score';
            changed.push({ contestant_id: row.id, criteria_id: column.id, score: value });
        }
        input.setAttribute('aria-invalid', String(invalid));
        status.textContent = (unsure ? 'Check digits · ' : '') + label;
        status.classList.toggle('attention', invalid || unsure || label === 'Replace draft');
    }
    get('review-count').textContent = [changed.length + ' to save', replacements + ' replacements',
        blanks + ' blank', errors + ' invalid'].join(' · ');
    get('replace-label').hidden = !replacements;
    if (!replacements) replace.checked = false;
    const blocked = busy || !!errors || !verify.checked || (!!replacements && !replace.checked);
    save.disabled = blocked || !changed.length;
    proposed = new Map(Object.entries(sheet.saved).map(([key, item]) => [key, item.value]));
    for (const cell of changed) proposed.set(cell.contestant_id + ':' + cell.criteria_id, cell.score);
    const missing = sheet.rows.length * sheet.columns.length - proposed.size;
    if (missing) get('review-count').textContent += ' · ' + missing + ' missing from full sheet';
    reviewButton.disabled = blocked || missing > 0 || !entries.some(e => !e.saved?.locked && e.input.value.trim());
    finalize.disabled = busy || !authorize.checked || !reviewed;
}

function clear() {
    entries = [];
    reviewed = null;
    complete.hidden = true;
    authorize.checked = false;
    verify.checked = replace.checked = false;
    get('review-rows').replaceChildren();
    get('sheet-review').hidden = true;
    message('');
}

function review(cells, kind, fileCount) {
    clear();
    source = kind;
    const fragment = document.createDocumentFragment();
    for (const cell of cells) {
        const { row, column, value, preview } = cell;
        const saved = sheet.saved[row.id + ':' + column.id];
        const tr = document.createElement('tr');
        tr.insertCell().textContent = '#' + row.number + ' · ' + row.name;
        tr.insertCell().textContent = column.name + ' / ' + column.max;
        tr.insertCell().append(preview || value);
        tr.insertCell().textContent = saved?.value ?? '—';
        const input = document.createElement('input');
        input.type = 'text';
        input.inputMode = 'decimal';
        input.value = value;
        input.setAttribute('aria-label', 'Score for #' + row.number + ' ' + column.name);
        if (saved?.locked) {
            input.disabled = true;
            input.dataset.locked = '1';
        }
        tr.insertCell().append(input);
        const entry = { ...cell, input, saved, status: tr.insertCell() };
        entries.push(entry);
        input.addEventListener('input', () => {
            entry.unsure = false;
            verify.checked = replace.checked = false;
            validate();
        });
        fragment.append(tr);
    }
    get('review-rows').append(fragment);
    get('review-label').textContent = fileCount + (fileCount === 1 ? ' file' : ' files') + ' · ' +
        (source === 'image' ? 'Compare every box with the handwriting, including blanks and decimals.' : 'Check the raw scores. Clear a value to skip it.');
    get('sheet-review').hidden = false;
    get('sheet-review').scrollIntoView({ block: 'start' });
}

async function load(files, kind) {
    if (!files.length) return;
    setBusy(true);
    try {
        if (files.length > 30) throw new Error('Choose up to 30 files at a time.');
        const cells = [], keys = new Set();
        for (const [i, file] of files.entries()) {
            message('Reading ' + (i + 1) + ' of ' + files.length + ' · ' + file.name);
            const photo = kind === 'image';
            if (file.size > (photo ? 20 : 8) * 1024 ** 2) throw new Error('Use photos under 20 MB and spreadsheets under 8 MB.');
            if (!(photo ? /\.(png|jpe?g|webp)$/i : /\.(csv|tsv|xlsx|xls|xlsm|xlsb|ods)$/i).test(file.name)) {
                throw new Error('Choose one of the supported file types.');
            }
            const rows = photo ? (await (await import('./photo')).photoCells(file, sheet)).cells
                : await spreadsheet({ bytes: await file.arrayBuffer() });
            for (const cell of rows) {
                const key = cell.row.id + ':' + cell.column.id;
                if (keys.has(key)) throw new Error('Duplicate score for #' + cell.row.number + ' · ' + cell.column.name + '. Check for repeated pages or files.');
                keys.add(key);
                cells.push(cell);
                if (cells.length > 2500) throw new Error('Import up to 2,500 scores at a time.');
            }
        }
        if (!cells.length) throw new Error('No scores were found. Fill in the template and try again.');
        review(cells, kind, files.length);
    } catch (error) {
        clear();
        message(error.message, true);
    } finally {
        setBusy(false);
    }
}

root.querySelectorAll('[data-upload]').forEach(button => {
    const fileInput = get(button.dataset.upload);
    button.addEventListener('click', () => {
        if (!entries.length || window.confirm('Replace the current preview and any edits?')) fileInput.click();
    });
    fileInput.addEventListener('change', () => {
        const files = Array.from(fileInput.files);
        fileInput.value = '';
        load(files, fileInput.id === 'sheet-files' ? 'spreadsheet' : 'image');
    });
});
get('sheet-judge').addEventListener('change', event => {
    if (entries.length && !window.confirm('Discard this preview and switch judges?')) {
        event.target.value = location.href.split('#')[0];
        return;
    }
    location.assign(event.target.value);
});
get('clear-import').addEventListener('click', clear);
verify.addEventListener('change', validate);
replace.addEventListener('change', validate);
function submission(scores) {
    return {
        source, version: sheet.version, event_id: sheet.event, score_revision: sheet.revision,
        scores, confirmed: verify.checked, overwrite: replace.checked,
    };
}

async function submit(payload) {
    setBusy(true);
    try {
        const response = await fetch(root.dataset.submit, {
            method: 'POST', body: JSON.stringify(payload),
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf },
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.success) throw new Error(data.message || 'Could not confirm the save. Reload and check judging progress.');
        location.assign(root.dataset.return);
    } catch (error) {
        message(error.message, true);
        setBusy(false);
    }
}

save.addEventListener('click', () => {
    validate();
    if (save.disabled) return;
    const payload = submission(changed);
    window.confirmAction('Save ' + changed.length + ' drafts for ' + sheet.judgeName + ' in ' + sheet.eventName + '? These scores will stay editable.',
        () => submit(payload), { title: 'Save reviewed scores?', danger: 'medium' });
});

reviewButton.addEventListener('click', () => {
    validate();
    if (reviewButton.disabled) return;
    // Include matching uploaded values so an already saved draft can also be finalized.
    reviewed = submission(entries.filter(e => !e.saved?.locked && e.input.value.trim()).map(e => ({
        contestant_id: e.row.id, criteria_id: e.column.id, score: e.input.value.trim(),
    })));
    const table = get('complete-scores');
    table.replaceChildren();
    for (const row of sheet.rows) {
        const tr = table.insertRow();
        tr.insertCell().textContent = '#' + row.number + ' · ' + row.name;
        for (const column of sheet.columns) {
            tr.insertCell().textContent = Number(proposed.get(row.id + ':' + column.id)).toFixed(2);
        }
    }
    get('sheet-review').hidden = true;
    complete.hidden = false;
    authorize.checked = false;
    finalize.disabled = true;
    complete.scrollIntoView({ block: 'start' });
});

get('edit-preview').addEventListener('click', () => {
    reviewed = null;
    complete.hidden = true;
    get('sheet-review').hidden = false;
    get('sheet-review').scrollIntoView({ block: 'start' });
});
authorize.addEventListener('change', () => { finalize.disabled = !authorize.checked || !reviewed; });
finalize.addEventListener('click', () => {
    if (busy || !reviewed || !authorize.checked) return;
    const payload = reviewed;
    window.confirmAction('Lock every score for ' + sheet.judgeName + ' in ' + sheet.eventName + '? The judge will no longer be able to edit them.', () => {
        window.startActionCountdown({
            title: 'Finalizing scores', message: 'The complete sheet will be locked in',
            cancel: 'Cancel finalization', icon: 'lock',
            onComplete: () => {
                if (reviewed === payload && authorize.checked && !busy) {
                    submit({ ...payload, finalize: true, confirm_finalization: true });
                }
            },
        });
    }, { title: 'Finalize all scores?' });
});
