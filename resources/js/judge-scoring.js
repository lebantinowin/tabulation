import { ScoreQueue } from './score-queue';
import { setupScoreViews } from './score-views';

function clampScore(input) {
    if (input.max !== '' && input.valueAsNumber > Number(input.max)) input.value = input.max;
}

export function setupCriterionScore(input) {
    const criteria = input.form.elements.criteria_id;
    const updateLimit = () => {
        input.max = criteria.selectedOptions[0]?.dataset.max ?? '100';
        document.getElementById('score-max-label').textContent = input.max;
        clampScore(input);
    };
    criteria.addEventListener('change', updateLimit);
    input.addEventListener('input', () => clampScore(input));
    updateLimit();
}

export function setupJudgeScoring(root) {
    setupScoreViews(root);
    const forms = [...root.querySelectorAll('.score-cell')];
    const endpoint = root.dataset.endpoint;
    const revision = Number(root.dataset.revision);
    const key = `tabulation:${new URL(endpoint).pathname}:judge:${root.dataset.judge}:event:${root.dataset.event}:v1` + (revision ? ':reset:' + revision : '');
    const status = root.querySelector('#sync-status');
    const retry = root.querySelector('#retry-scores');
    const finalize = root.querySelector('#finalize-scores');
    const timers = new Map();
    const sameScore = (a, b) => a !== '' && b !== '' && Number(a) === Number(b);
    const formFor = data => forms.find(form => form.dataset.contestant === String(data.contestant_id) && form.dataset.criteria === String(data.criteria_id));
    const reportError = error => {
        const notice = root.querySelector('#score-storage-error');
        notice.textContent = `Unable to safely save scores: ${error.message} Keep this page open until resolved.`;
        notice.hidden = false;
        if (finalize) finalize.disabled = true;
    };

    const queue = new ScoreQueue({
        storage: localStorage, key,
        withLock: task => navigator.locks ? navigator.locks.request(key, { ifAvailable: true }, lock => lock ? task() : undefined) : task(),
        send: async data => {
            if (!navigator.onLine) throw new Error('Offline. Your score is pending on this device.');
            const response = await fetch(endpoint, {
                method: 'POST', credentials: 'same-origin', signal: AbortSignal.timeout(15000),
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf },
                body: JSON.stringify({ ...data, score_revision: revision }),
            });
            let body;
            try { body = await response.json(); } catch {
                throw Object.assign(new Error('Sign in again to sync. Your pending scores are preserved.'), { status: 401 });
            }
            if (!response.ok || body.success !== true) {
                const message = [401, 419].includes(response.status) ? 'Sign in again to sync. Your pending scores are preserved.'
                    : Object.values(body.errors ?? {}).flat().join(' ') || body.message || 'The server rejected this score.';
                throw Object.assign(new Error(message), { status: response.status });
            }
            return body;
        },
        notify: (state, entry, score) => {
            const form = formFor(entry.data);
            if (form) {
                const message = form.querySelector('.cell-status');
                form.dataset.state = state;
                if (state === 'saved') {
                    const wasSaved = form.dataset.originalSaved !== '' && form.dataset.originalSaved !== undefined;
                    form.dataset.scoreId = String(score.id);
                    form.dataset.saved = String(score.score);
                    if (form.dataset.originalSaved === '') form.dataset.originalSaved = String(score.score);
                    message.textContent = sameScore(form.elements.score.value, form.dataset.saved)
                        ? (wasSaved ? 'Updated & saved · can be updated again' : 'Saved · can be updated')
                        : 'Saved value changed locally · unsaved update';
                } else {
                    const hasSavedValue = form.dataset.originalSaved !== '';
                    message.textContent = state === 'saving'
                        ? (hasSavedValue ? 'Saving update…' : 'Saving…')
                        : state === 'error'
                            ? (entry.retryable ? `Pending retry: ${entry.error}` : `Needs attention: ${entry.error}`)
                            : hasSavedValue
                                ? 'Unsaved update · pending on this device'
                                : (navigator.onLine ? 'Pending save' : 'Pending connection · stored on this device');
                }
            }
            refresh();
        },
    });

    function refresh() {
        const entries = queue.entries();
        const errors = entries.filter(entry => entry.error && !entry.retryable).length;
        const dirty = forms.some(form => !sameScore(form.elements.score.value, form.dataset.saved));
        status.textContent = root.dataset.finalized === '1' ? 'All scores finalized'
            : !forms.length ? 'No scores to enter'
            : entries.length ? `${entries.length} pending score${entries.length === 1 ? '' : 's'}${errors ? ` · ${errors} need attention` : ''}`
            : dirty ? 'Score sheet is incomplete' : 'All scores saved';
        retry.hidden = !entries.some(entry => entry.error);
        retry.disabled = entries.length === 0 || !navigator.onLine;
        if (finalize) {
            finalize.disabled = !navigator.onLine || !root.querySelector('#score-storage-error').hidden
                || entries.length > 0 || dirty || !forms.length || forms.some(form => !form.elements.score.validity.valid);
        }
        root.querySelectorAll('.contestant-scorecard').forEach(card => {
            const cells = [...card.querySelectorAll('.score-cell')];
            const saved = cells.filter(form => sameScore(form.elements.score.value, form.dataset.saved)).length;
            const pending = cells.some(form =>
                (form.elements.score.value !== '' && !sameScore(form.elements.score.value, form.dataset.saved)) ||
                entries.some(entry => Number(entry.data.contestant_id) === Number(form.dataset.contestant) &&
                    Number(entry.data.criteria_id) === Number(form.dataset.criteria)));
            const complete = saved === cells.length && cells.length > 0 && !pending;
            const finalized = cells.length > 0 && cells.every(form => form.dataset.finalized === '1');

            card.classList.toggle('is-scored', saved > 0);
            card.classList.toggle('is-complete', complete);
            card.classList.toggle('has-update', pending);

            const points = card.querySelector('.saved-points');
            if (points) {
                points.hidden = !complete;
                if (complete) {
                    const total = cells.reduce((sum, form) => sum + Math.round(Number(form.dataset.saved) * 100), 0);
                    points.querySelector('strong').textContent = (total / 100).toFixed(2);
                }
            }

            const progress = card.querySelector('.contestant-progress');
            if (finalized) progress.textContent = 'Finalized';
            else if (pending) progress.textContent = 'Update pending';
            else if (complete) progress.textContent = 'Complete';
            else if (saved === 0) progress.textContent = 'Not scored';
            else progress.textContent = saved + ' of ' + cells.length + ' scored';
        });
    }

    const flush = options => {
        if (root.dataset.finalized !== '1') return queue.flush(options).catch(reportError);
    };
    for (const form of forms) {
        const input = form.elements.score;
        const enqueue = () => {
            if (input.disabled || !input.checkValidity()) return false;
            try {
                queue.enqueue({ contestant_id: Number(form.dataset.contestant), criteria_id: Number(form.dataset.criteria), score: input.value });
                return true;
            } catch (error) { reportError(error); return false; }
        };
        input.addEventListener('input', () => {
            clampScore(input);
            clearTimeout(timers.get(form));
            if (sameScore(input.value, form.dataset.saved)) {
                form.querySelector('.cell-status').textContent = form.dataset.originalSaved !== '' ? 'Saved · can be updated' : 'Not scored';
            } else if (input.checkValidity()) {
                form.querySelector('.cell-status').textContent = form.dataset.originalSaved !== '' ? 'Unsaved update · pending save' : 'Unsaved score · pending save';
            }
            if (enqueue()) timers.set(form, setTimeout(() => flush(), 750));
            else {
                form.querySelector('.cell-status').textContent = `Enter a score from 0 to ${input.max}, with at most two decimal places.`;
                refresh();
            }
        });
        form.addEventListener('submit', event => {
            event.preventDefault();
            clearTimeout(timers.get(form));
            if (enqueue()) flush();
        });
    }

    function restore() {
        queue.entries().forEach(entry => {
            const form = formFor(entry.data);
            if (!form) return;
            if (form.elements.score.disabled) return;
            form.elements.score.value = entry.data.score;
            form.querySelector('.cell-status').textContent = entry.error ? `Needs attention: ${entry.error}` : 'Pending save · restored from this device';
        });
        refresh();
    }
    try {
        root.querySelector('#legacy-queue-notice').hidden = !localStorage.getItem('pendingScores');
        restore();
        flush();
    } catch (error) { reportError(error); }
    retry.addEventListener('click', () => flush({ retryRejected: true }));
    window.addEventListener('online', () => { refresh(); flush({ retryRejected: true }); });
    window.addEventListener('offline', () => { refresh(); });
    window.addEventListener('storage', event => { if (event.key === key) { try { restore(); } catch (error) { reportError(error); } } });
    root.querySelector('#finalize-scores-form')?.addEventListener('submit', event => {
        event.preventDefault();
        const form = event.currentTarget;
        refresh();
        if (finalize.disabled) return;
        const reviewed = forms.map(cell => cell.dataset.saved);
        window.confirmAction('Finalize all scores for every contestant? Your scores will be locked.', () => {
            window.startActionCountdown({
                title: 'Finalizing Scores', message: 'Your scores will be finalized in',
                cancel: 'Cancel Finalization', icon: 'lock',
                onComplete: () => {
                    refresh();
                    if (finalize.disabled || forms.some((cell, i) => cell.dataset.saved !== reviewed[i])) {
                        status.textContent = 'Finalization canceled. Check your connection and review the saved scores.';
                        return;
                    }
                    finalize.disabled = true;
                    form.submit();
                },
            });
        }, { title: 'Finalize all scores?' });
    });
    setInterval(() => { if (navigator.onLine && document.visibilityState === 'visible') flush(); }, 10000);

    const pollPerforming = async () => {
        if (!navigator.onLine || document.visibilityState !== 'visible') return;
        try {
            const response = await fetch(root.dataset.performingEndpoint, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;
            const data = await response.json();
            root.querySelectorAll('.contestant-scorecard').forEach(card => {
                const performing = Number(card.dataset.contestant) === Number(data.current_contestant_id);
                card.classList.toggle('is-performing', performing);
                card.querySelector('.performing-label').hidden = !performing;
                if (performing) root.querySelector('#performing-status').textContent = `Currently Performing: #${card.dataset.number} ${card.dataset.name}`;
            });
            if (!data.current_contestant_id) root.querySelector('#performing-status').textContent = 'Scores save automatically after you finish typing.';
        } catch { /* A polling failure must not interrupt score entry. */ }
    };
    pollPerforming();
    setInterval(pollPerforming, 5000);
}
