import { existsSync } from 'node:fs';
import { join } from 'node:path';
import { loadConfigFile, listConfigNames } from '@agent-forge/filesystem-index';
export class SyncStorage {
    rootDir;
    syncDir = null;
    constructor(rootDir) {
        this.rootDir = rootDir;
        this.syncDir = this.findSyncDir();
    }
    findSyncDir() {
        const candidates = [
            join(this.rootDir, 'config/sync'),
            join(this.rootDir, 'web/sites/default/files/config/sync'),
            join(this.rootDir, 'web/sites/default/config/sync'),
        ];
        for (const c of candidates) {
            if (existsSync(c))
                return c;
        }
        return null;
    }
    getSyncDir() {
        return this.syncDir;
    }
    async read(name) {
        if (!this.syncDir)
            return null;
        try {
            const result = await loadConfigFile(this.syncDir, name);
            return result?.data || null;
        }
        catch {
            return null;
        }
    }
    async list(prefix) {
        if (!this.syncDir)
            return [];
        try {
            const names = await listConfigNames(this.syncDir);
            return prefix ? names.filter(n => n.startsWith(prefix)) : names;
        }
        catch {
            return [];
        }
    }
}
