export class ScoreQueue {
    constructor({ storage, key, send, notify = () => {}, id = () => crypto.randomUUID(), withLock = task => task() }) {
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
                    if (response?.success !== true || !response.score) throw new Error('The server did not confirm this score.');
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
