export function createRevisionId() {
    if (globalThis.crypto?.randomUUID && typeof globalThis.crypto.randomUUID === 'function') {
        return globalThis.crypto.randomUUID();
    }

    if (globalThis.crypto?.getRandomValues && typeof globalThis.crypto.getRandomValues === 'function') {
        const bytes = new Uint8Array(16);
        globalThis.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = [...bytes].map(byte => byte.toString(16).padStart(2, '0'));
        return `${hex.slice(0, 4).join('')}-${hex.slice(4, 6).join('')}-${hex.slice(6, 8).join('')}-${hex.slice(8, 10).join('')}-${hex.slice(10).join('')}`;
    }

    return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}-${Math.random().toString(36).slice(2)}`;
}

export class ScoreQueue {
    constructor({ storage, key, send, notify = () => {}, id = createRevisionId, withLock = task => task() }) {
        Object.assign(this, { storage, key, send, notify, id, withLock });
        this.inFlight = null;
    }

    entries() {
        const raw = this.storage.getItem(this.key);
        const entries = raw === null ? [] : JSON.parse(raw);
        if (!Array.isArray(entries) || entries.some(item => !item?.revision || !item?.data?.contestant_id || !item?.data?.criteria_id)) {
            throw new Error('The offline queue could not be read. Keep this browser open and contact an administrator.');
        }
        return entries;
    }

    write(entries) {
        this.storage.setItem(this.key, JSON.stringify(entries));
    }

    cell(data) {
        return `${data.contestant_id}:${data.criteria_id}`;
    }

    enqueue(data) {
        const entry = { data: { ...data }, revision: this.id(), error: null, retryable: true };
        const entries = this.entries().filter(item => this.cell(item.data) !== this.cell(data));
        this.write([...entries, entry]);
        this.notify('queued', entry);
        return entry;
    }

    flush({ retryRejected = false } = {}) {
        if (this.inFlight) return this.inFlight;
        this.inFlight = Promise.resolve().then(() => this.withLock(async () => {
            const attempted = new Set();
            while (true) {
                const entry = this.entries().find(item => !attempted.has(item.revision) && (!item.error || item.retryable || retryRejected));
                if (!entry) break;
                attempted.add(entry.revision);
                this.notify('saving', entry);
                let response;
                try {
                    response = await this.send(entry.data);
                    const saved = response?.score;
                    if (response?.success !== true || !saved?.id || this.cell(saved) !== this.cell(entry.data)
                        || saved.score == null || saved.score === '' || Number(saved.score) !== Number(entry.data.score)) {
                        throw new Error('The server did not confirm this score.');
                    }
                } catch (error) {
                    const entries = this.entries();
                    const current = entries.find(item => item.revision === entry.revision);
                    if (current) {
                        current.error = error.message || 'Unable to reach the server.';
                        current.retryable = !error.status || error.status >= 500 || error.status === 429;
                        this.write(entries);
                        this.notify('error', current);
                    }
                    if (!error.status || [401, 419, 429].includes(error.status) || error.status >= 500) break;
                    continue;
                }
                const entries = this.entries();
                // An acknowledgement for an older value must never remove a newer edit.
                if (entries.some(item => item.revision === entry.revision)) {
                    this.write(entries.filter(item => item.revision !== entry.revision));
                    this.notify('saved', entry, response.score);
                }
            }
        })).finally(() => { this.inFlight = null; });
        return this.inFlight;
    }
}
