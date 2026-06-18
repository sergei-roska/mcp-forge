import { withImmediate } from '../sqlite.js';
export class FingerprintsRepo {
    db;
    constructor(db) {
        this.db = db;
    }
    upsert(fp) {
        const row = {
            size_bytes: null,
            mtime_ns: null,
            content_hash_sha256: null,
            status: null,
            retry_count: 0,
            last_indexed_at: null,
            schema_version: null,
            ...fp,
        };
        this.db
            .prepare(`INSERT INTO file_fingerprints
          (project_path, file_path, size_bytes, mtime_ns, content_hash_sha256,
           status, retry_count, last_indexed_at, schema_version)
         VALUES
          (@project_path, @file_path, @size_bytes, @mtime_ns, @content_hash_sha256,
           @status, @retry_count, @last_indexed_at, @schema_version)
         ON CONFLICT(project_path, file_path) DO UPDATE SET
          size_bytes          = excluded.size_bytes,
          mtime_ns            = excluded.mtime_ns,
          content_hash_sha256 = excluded.content_hash_sha256,
          status              = excluded.status,
          retry_count         = excluded.retry_count,
          last_indexed_at     = excluded.last_indexed_at,
          schema_version      = excluded.schema_version`)
            .run(row);
    }
    upsertBatch(fps) {
        if (fps.length === 0)
            return;
        withImmediate(this.db, () => {
            for (const fp of fps)
                this.upsert(fp);
        });
    }
    getByPath(projectPath, filePath) {
        return this.db
            .prepare('SELECT * FROM file_fingerprints WHERE project_path = ? AND file_path = ?')
            .get(projectPath, filePath);
    }
    getPendingParse(projectPath) {
        return this.db
            .prepare(`SELECT * FROM file_fingerprints
         WHERE project_path = ? AND status IN ('pending_parse', 'error')
           AND retry_count < 3`)
            .all(projectPath);
    }
    incrementRetry(projectPath, filePath) {
        this.db
            .prepare(`UPDATE file_fingerprints
         SET retry_count = retry_count + 1
         WHERE project_path = ? AND file_path = ?`)
            .run(projectPath, filePath);
    }
    updateStatus(projectPath, filePath, status) {
        this.db
            .prepare(`UPDATE file_fingerprints SET status = ? WHERE project_path = ? AND file_path = ?`)
            .run(status, projectPath, filePath);
    }
    listByProject(projectPath) {
        return this.db
            .prepare('SELECT * FROM file_fingerprints WHERE project_path = ?')
            .all(projectPath);
    }
    deleteByFilePaths(projectPath, filePaths) {
        if (filePaths.length === 0)
            return;
        const placeholders = filePaths.map(() => '?').join(', ');
        withImmediate(this.db, () => {
            this.db
                .prepare(`DELETE FROM file_fingerprints WHERE project_path = ? AND file_path IN (${placeholders})`)
                .run(projectPath, ...filePaths);
        });
    }
}
