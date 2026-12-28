import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ScoreQueue, createRevisionId } from '../../resources/js/score-queue.js';

const cell = (score = 40) => ({ contestant_id: 1, criteria_id: 1, score });
const confirmed = data => ({ success: true, score: { id: 1, ...data } });
function fixture(options = {}) {
    const data = new Map();
    const storage = { getItem: key => data.get(key) ?? null, setItem: (key, value) => data.set(key, value) };
    let revision = 0;
    const queue = new ScoreQueue({ storage, key: 'judge:1:event:1', id: () => String(++revision), send: async data => confirmed(data), ...options });
    return { queue, storage, data };
}

test('revision IDs remain available when crypto.randomUUID is missing', () => {
    const first = createRevisionId();
    const second = createRevisionId();
    assert.equal(typeof first, 'string');
    assert.ok(first.length > 0);
    assert.notEqual(first, second);
});

test('only confirmed successful submissions leave the queue', async () => {
    const { queue } = fixture();
    queue.enqueue(cell());
    await queue.flush();
    assert.equal(queue.entries().length, 0);
});

test('validation failures retain the score and the server message', async () => {
    let calls = 0;
    const { queue } = fixture({ send: async () => { calls++; throw Object.assign(new Error('Score is locked'), { status: 423 }); } });
    queue.enqueue(cell());
    await queue.flush();
    await queue.flush();
    assert.equal(calls, 1);
    assert.equal(queue.entries()[0].data.score, 40);
    assert.equal(queue.entries()[0].error, 'Score is locked');
    await queue.flush({ retryRejected: true });
    assert.equal(calls, 2);
});

test('network failures retain data and retry successfully', async () => {
    let online = false;
    const { queue } = fixture({ send: async data => { if (!online) throw new Error('Offline'); return confirmed(data); } });
    queue.enqueue(cell());
    await queue.flush();
    assert.equal(queue.entries().length, 1);
    online = true;
    await queue.flush();
    assert.equal(queue.entries().length, 0);
});

test('an HTTP success without an application acknowledgement retains data', async () => {
    const { queue } = fixture({ send: async () => ({ success: false }) });
    queue.enqueue(cell());
    await queue.flush();
    assert.equal(queue.entries().length, 1);
});

test('newer edits replace older queued values for the same cell', () => {
    const { queue } = fixture();
    queue.enqueue(cell(20));
    queue.enqueue(cell(45));
    assert.equal(queue.entries().length, 1);
    assert.equal(queue.entries()[0].data.score, 45);
});

test('a late acknowledgement cannot erase a newer edit', async () => {
    let release;
    let started;
    const startedPromise = new Promise(resolve => { started = resolve; });
    const sent = [];
    const { queue } = fixture({ send: async data => {
        sent.push(data.score);
        if (sent.length === 1) { started(); await new Promise(resolve => { release = resolve; }); }
        return confirmed(data);
    } });
    queue.enqueue(cell(20));
    const flush = queue.flush();
    await startedPromise;
    queue.enqueue(cell(45));
    release();
    await flush;
    assert.deepEqual(sent, [20, 45]);
    assert.equal(queue.entries().length, 0);
});

test('concurrent flush calls share one request', async () => {
    let calls = 0;
    const { queue } = fixture({ send: async data => { calls++; return confirmed(data); } });
    queue.enqueue(cell());
    await Promise.all([queue.flush(), queue.flush(), queue.flush()]);
    assert.equal(calls, 1);
});

test('queues survive reload and remain isolated by judge and event', () => {
    const { queue, storage } = fixture();
    queue.enqueue(cell());
    const restored = new ScoreQueue({ storage, key: queue.key, send: async data => confirmed(data) });
    const otherJudge = new ScoreQueue({ storage, key: 'judge:2:event:1', send: async data => confirmed(data) });
    const otherEvent = new ScoreQueue({ storage, key: 'judge:1:event:2', send: async data => confirmed(data) });
    assert.equal(restored.entries()[0].data.score, 40);
    assert.equal(otherJudge.entries().length, 0);
    assert.equal(otherEvent.entries().length, 0);
});

test('unreadable storage is preserved instead of silently replaced', () => {
    const { queue, data } = fixture();
    data.set(queue.key, '{broken');
    assert.throws(() => queue.enqueue(cell()));
    assert.equal(data.get(queue.key), '{broken');
});

test('a failed local write never claims that a score is queued', () => {
    let notified = false;
    const { queue } = fixture({ storage: { getItem: () => null, setItem: () => { throw new Error('Storage full'); } }, notify: () => { notified = true; } });
    assert.throws(() => queue.enqueue(cell()));
    assert.equal(notified, false);
});

test('session expiry retains every queued score and stops the sync', async () => {
    let calls = 0;
    const { queue } = fixture({ send: async () => { calls++; throw Object.assign(new Error('Sign in again'), { status: 419 }); } });
    queue.enqueue(cell());
    queue.enqueue({ ...cell(), criteria_id: 2 });
    await queue.flush();
    assert.equal(calls, 1);
    assert.equal(queue.entries().length, 2);
});

test('a rejected cell does not prevent other valid cells from syncing', async () => {
    const { queue } = fixture({ send: async data => {
        if (data.criteria_id === 1) throw Object.assign(new Error('Invalid score'), { status: 422 });
        return confirmed(data);
    } });
    queue.enqueue(cell());
    queue.enqueue({ ...cell(), criteria_id: 2 });
    await queue.flush();
    assert.equal(queue.entries().length, 1);
    assert.equal(queue.entries()[0].data.criteria_id, 1);
});

test('a mismatched acknowledgement cannot remove the queued score', async () => {
    for (const wrong of [{ criteria_id: 3 }, { contestant_id: 2 }, { score: 0 }, { id: null }]) {
        const { queue } = fixture({ send: async data => confirmed({ ...data, ...wrong }) });
        const pending = queue.enqueue(cell());
        await queue.flush();
        assert.equal(queue.entries()[0].revision, pending.revision);
        assert.match(queue.entries()[0].error, /did not confirm/);
    }
});

test('a saved zero matches a decimal-formatted acknowledgement', async () => {
    const { queue } = fixture({ send: async data => confirmed({ ...data, score: '0.00' }) });
    queue.enqueue(cell('0'));
    await queue.flush();
    assert.deepEqual(queue.entries(), []);
});
