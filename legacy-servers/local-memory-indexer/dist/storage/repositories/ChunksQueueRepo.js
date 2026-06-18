import { withImmediate } from '../sqlite.js';
import { SCHEMA_VERSION } from '../../constants.js';
export class ChunksQueueRepo {
    db;
    constructor(db) {
        this.db = db;
    }
    insertBatch(chunks) {
        if (chunks.length === 0)
            return;
        // Validate schema_version on every chunk before writing to SQLite.
        // Must match SCHEMA_VERSION exactly — any mismatch (including 'unknown') is an error.
        for (const chunk of chunks) {
            if (!chunk.schema_version) {
                throw new Error(`Chunk ${chunk.chunk_id} is missing required field 'schema_version'. ` +
                    'All chunkers must set schema_version = SCHEMA_VERSION.');
            }
            if (chunk.schema_version !== SCHEMA_VERSION) {
                throw new Error(`[schema_version] Chunk ${chunk.chunk_id} has schema_version='${chunk.schema_version}', expected '${SCHEMA_VERSION}'. Possible version drift.`);
            }
        }
        const stmt = this.db.prepare(`INSERT INTO chunks_queue
        (chunk_id, project_path, file_path, start_line, end_line,
         raw_text, enriched_text, content_hash, ast_metadata,
         embedding_status, priority, retry_count, created_at, updated_at, schema_version)
       VALUES
        (@chunk_id, @project_path, @file_path, @start_line, @end_line,
         @raw_text, @enriched_text, @content_hash, @ast_metadata,
         @embedding_status, @priority, @retry_count, @created_at, @updated_at, @schema_version)
       ON CONFLICT(chunk_id) DO UPDATE SET
        raw_text         = excluded.raw_text,
        enriched_text    = excluded.enriched_text,
        content_hash     = excluded.content_hash,
        ast_metadata     = excluded.ast_metadata,
        embedding_status = excluded.embedding_status,
        priority         = excluded.priority,
        updated_at       = excluded.updated_at,
        schema_version   = excluded.schema_version`);
        withImmediate(this.db, () => {
            for (const chunk of chunks) {
                const row = {
                    start_line: null,
                    end_line: null,
                    raw_text: null,
                    enriched_text: null,
                    content_hash: null,
                    ast_metadata: null,
                    embedding_status: null,
                    priority: 1,
                    retry_count: 0,
                    created_at: null,
                    updated_at: null,
                    ...chunk,
                };
                stmt.run(row);
            }
        });
    }
    getPendingBatch(projectPath, batchSize) {
        return this.db
            .prepare(`SELECT * FROM chunks_queue
         WHERE project_path = ? AND embedding_status = 'pending'
         ORDER BY priority DESC, created_at ASC
         LIMIT ?`)
            .all(projectPath, batchSize);
    }
    markEmbedded(chunkIds) {
        if (chunkIds.length === 0)
            return;
        const now = Date.now();
        const placeholders = chunkIds.map(() => '?').join(', ');
        withImmediate(this.db, () => {
            this.db
                .prepare(`UPDATE chunks_queue
           SET embedding_status = 'embedded', updated_at = ?, schema_version = ?
           WHERE chunk_id IN (${placeholders})`)
                .run(now, SCHEMA_VERSION, ...chunkIds);
        });
    }
    markError(chunkIds) {
        if (chunkIds.length === 0)
            return;
        const now = Date.now();
        const placeholders = chunkIds.map(() => '?').join(', ');
        withImmediate(this.db, () => {
            this.db
                .prepare(`UPDATE chunks_queue
           SET embedding_status = 'error',
               retry_count = retry_count + 1,
               updated_at = ?
           WHERE chunk_id IN (${placeholders})`)
                .run(now, ...chunkIds);
        });
    }
    markStaleByFile(projectPath, filePath) {
        const now = Date.now();
        this.db
            .prepare(`UPDATE chunks_queue
         SET embedding_status = 'stale', updated_at = ?
         WHERE project_path = ? AND file_path = ? AND embedding_status != 'stale'`)
            .run(now, projectPath, filePath);
    }
    countPending(projectPath) {
        const row = this.db
            .prepare(`SELECT COUNT(*) as n FROM chunks_queue
         WHERE project_path = ? AND embedding_status = 'pending'`)
            .get(projectPath);
        return row.n;
    }
    countEmbedded(projectPath) {
        const row = this.db
            .prepare(`SELECT COUNT(*) as n FROM chunks_queue
         WHERE project_path = ? AND embedding_status = 'embedded'`)
            .get(projectPath);
        return row.n;
    }
    countAll(projectPath) {
        const row = this.db
            .prepare(`SELECT COUNT(*) as n FROM chunks_queue WHERE project_path = ?`)
            .get(projectPath);
        return row.n;
    }
    getEmbeddedIds(projectPath, limit = 500) {
        const rows = this.db
            .prepare(`SELECT chunk_id FROM chunks_queue
         WHERE project_path = ? AND embedding_status = 'embedded'
         LIMIT ?`)
            .all(projectPath, limit);
        return rows.map((r) => r.chunk_id);
    }
    markPending(chunkIds) {
        if (chunkIds.length === 0)
            return;
        const now = Date.now();
        const placeholders = chunkIds.map(() => '?').join(', ');
        withImmediate(this.db, () => {
            this.db
                .prepare(`UPDATE chunks_queue
           SET embedding_status = 'pending', updated_at = ?
           WHERE chunk_id IN (${placeholders})`)
                .run(now, ...chunkIds);
        });
    }
    deleteByFilePaths(projectPath, filePaths) {
        if (filePaths.length === 0)
            return;
        const placeholders = filePaths.map(() => '?').join(', ');
        withImmediate(this.db, () => {
            this.db
                .prepare(`DELETE FROM chunks_queue WHERE project_path = ? AND file_path IN (${placeholders})`)
                .run(projectPath, ...filePaths);
        });
    }
    setEnrichedText(chunkId, enrichedText) {
        const now = Date.now();
        this.db
            .prepare(`UPDATE chunks_queue SET enriched_text = ?, updated_at = ? WHERE chunk_id = ?`)
            .run(enrichedText, now, chunkId);
    }
}
