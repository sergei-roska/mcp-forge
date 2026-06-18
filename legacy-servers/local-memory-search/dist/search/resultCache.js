import { createHash } from 'node:crypto';
import { RESULT_CACHE_TTL_MS, RESULT_CACHE_MAX_ENTRIES, SCHEMA_VERSION } from '../constants.js';
export class ResultCache {
    ttlMs;
    maxEntries;
    map = new Map();
    constructor(ttlMs = RESULT_CACHE_TTL_MS, maxEntries = RESULT_CACHE_MAX_ENTRIES) {
        this.ttlMs = ttlMs;
        this.maxEntries = maxEntries;
    }
    static key(parts) {
        const canonical = JSON.stringify({ ...parts, schema: SCHEMA_VERSION });
        return createHash('sha256').update(canonical).digest('hex');
    }
    get(key, now = Date.now()) {
        const entry = this.map.get(key);
        if (!entry)
            return undefined;
        if (entry.expiresAt <= now) {
            this.map.delete(key);
            return undefined;
        }
        // LRU touch: re-insert to move to the end.
        this.map.delete(key);
        this.map.set(key, entry);
        return entry.value;
    }
    set(key, value, now = Date.now()) {
        if (this.map.has(key))
            this.map.delete(key);
        this.map.set(key, { value, expiresAt: now + this.ttlMs });
        while (this.map.size > this.maxEntries) {
            const oldest = this.map.keys().next().value;
            if (oldest === undefined)
                break;
            this.map.delete(oldest);
        }
    }
    clear() {
        this.map.clear();
    }
    get size() {
        return this.map.size;
    }
}
