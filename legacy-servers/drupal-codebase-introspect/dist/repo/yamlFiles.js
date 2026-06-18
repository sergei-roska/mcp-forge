import { listFiles } from '@agent-forge/filesystem-index';
import { readFile } from 'node:fs/promises';
import { load } from 'js-yaml';
export class YamlScanner {
    rootDir;
    cache = {};
    constructor(rootDir) {
        this.rootDir = rootDir;
    }
    async scan(extension) {
        if (this.cache[extension]) {
            return this.cache[extension];
        }
        const files = await listFiles(this.rootDir, {
            include: [`*${extension}`],
        });
        const results = [];
        for (const f of files) {
            try {
                const raw = await readFile(f.path, 'utf-8');
                const data = load(raw);
                if (data) {
                    results.push({ file: f.relativePath, data });
                }
            }
            catch {
                // Ignore read/parse errors
            }
        }
        this.cache[extension] = results;
        return results;
    }
}
