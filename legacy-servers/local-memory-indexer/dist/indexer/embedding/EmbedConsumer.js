import { ChunksQueueRepo } from '../../storage/repositories/ChunksQueueRepo.js';
import { IndexRunsRepo } from '../../storage/repositories/IndexRunsRepo.js';
import { IndexStatsRepo } from '../../storage/repositories/IndexStatsRepo.js';
import { FingerprintsRepo } from '../../storage/repositories/FingerprintsRepo.js';
import { openChunksTable } from '../../storage/lancedb.js';
import { probeVectorDim } from './EmbeddingBackendFactory.js';
import { createEmbeddingBackend } from './EmbeddingBackendFactory.js';
import { GraniteEnricher } from '../enrichment/GraniteEnricher.js';
import { SCHEMA_VERSION } from '../../constants.js';
import { getConfig } from '../../config.js';
import { IndexerError, ErrorCode } from '../../errors/codes.js';
import { withLanceDbRetry, isLockError } from '../../errors/retry.js';
import { assertSchemaVersion } from '../../storage/lancedb.js';
import { rootLogger } from '../../observability/logger.js';
function buildRecord(chunk, vector, enrichResult, mtimeNs) {
    let meta = {};
    try {
        meta = JSON.parse(chunk.ast_metadata ?? '{}');
    }
    catch { /* noop */ }
    const text = chunk.enriched_text ?? chunk.raw_text ?? '';
    return {
        chunk_id: chunk.chunk_id,
        project_path: chunk.project_path,
        file_path: chunk.file_path,
        start_line: chunk.start_line ?? 0,
        end_line: chunk.end_line ?? 0,
        text,
        raw_text: chunk.raw_text ?? '',
        vector: Float32Array.from(vector),
        language: meta.language ?? '',
        node_type: meta.node_type ?? '',
        class_name: meta.class_name ?? '',
        function_name: meta.function_name ?? '',
        symbol_path: meta.symbol_path ?? '',
        content_hash: chunk.content_hash ?? '',
        mtime_ns: mtimeNs,
        last_commit_hash: '',
        tags: enrichResult?.tags ?? [],
        summary: enrichResult?.summary ?? '',
        schema_version: SCHEMA_VERSION,
        indexed_at: BigInt(Date.now()),
    };
}
// ── EmbedConsumer ─────────────────────────────────────────────────────────────
export class EmbedConsumer {
    db;
    projectPath;
    _backendOverride;
    pauseRequested = false;
    pausePromise = null;
    pauseResolve = null;
    activeBackend = null;
    chunks;
    runs;
    stats;
    fps;
    mtimeCache = new Map();
    constructor(db, projectPath, 
    /** Inject a pre-built backend (used in tests to avoid Ollama dependency). */
    _backendOverride) {
        this.db = db;
        this.projectPath = projectPath;
        this._backendOverride = _backendOverride;
        this.chunks = new ChunksQueueRepo(db);
        this.runs = new IndexRunsRepo(db);
        this.stats = new IndexStatsRepo(db);
        this.fps = new FingerprintsRepo(db);
    }
    /** Signal the loop to stop after the current batch completes. */
    requestPause() {
        if (this.pauseRequested)
            return;
        this.pauseRequested = true;
        this.activeBackend?.cancel?.();
        if (!this.pausePromise) {
            this.pausePromise = new Promise((resolve) => {
                this.pauseResolve = resolve;
            });
        }
    }
    /** Resolves once pause takes effect (current batch finished or loop exited). */
    waitForPause() {
        return this.pausePromise ?? Promise.resolve();
    }
    resolvePauseWaiters() {
        this.pauseResolve?.();
        this.pauseResolve = null;
        this.pausePromise = null;
    }
    async run(runId, opts = {}) {
        const cfg = getConfig();
        const log = rootLogger.child({ run_id: runId, phase: 'embedding' });
        const runStart = Date.now();
        const result = {
            chunks_embedded: 0,
            chunks_errored: 0,
            batches_processed: 0,
            backend_used: 'ollama',
            paused: false,
            interrupted: false,
        };
        // Resolve backend and probe vector dimension
        let backend;
        try {
            backend = this._backendOverride ?? await createEmbeddingBackend({ backend: opts.backend });
        }
        catch (err) {
            this.runs.update(runId, {
                status: 'paused',
                error: err instanceof Error ? err.message : String(err),
                updated_at: Date.now(),
            });
            throw new IndexerError(ErrorCode.EMBEDDING_BACKEND_UNAVAILABLE, err instanceof Error ? err.message : String(err));
        }
        this.activeBackend = backend;
        result.backend_used = backend.name;
        const vectorDim = await probeVectorDim(backend);
        const batchSize = opts.batchSize ?? backend.batchSize;
        // Open LanceDB table (create with correct dims if new)
        let table;
        try {
            table = await withLanceDbRetry(() => openChunksTable(this.projectPath, vectorDim));
        }
        catch (err) {
            this.runs.update(runId, { status: 'interrupted', error: String(err), updated_at: Date.now() });
            result.interrupted = true;
            return result;
        }
        // Optional enricher
        const enricher = opts.enrich !== false
            ? new GraniteEnricher(cfg.enrichModel, cfg.ollamaBaseUrl)
            : null;
        this.runs.update(runId, {
            status: 'running',
            backend_used: backend.name,
            updated_at: Date.now(),
        });
        // ── Main loop ────────────────────────────────────────────────────────────
        const maxConsecutiveErrors = 3;
        let consecutiveErrors = 0;
        while (true) {
            if (this.pauseRequested) {
                this.runs.update(runId, { status: 'paused', updated_at: Date.now() });
                result.paused = true;
                this.resolvePauseWaiters();
                break;
            }
            const batch = this.chunks.getPendingBatch(this.projectPath, batchSize);
            if (batch.length === 0)
                break; // all embedded
            log.info('processing batch', {
                batch_size: batch.length,
                batches_processed: result.batches_processed,
                chunks_embedded_so_far: result.chunks_embedded,
                backend: backend.name,
            });
            try {
                const enrichResults = await this.enrichBatch(batch, enricher);
                const vectors = await this.embedBatch(batch, enrichResults, backend, { timeoutMs: 60_000 });
                await this.upsertBatch(table, batch, vectors, enrichResults);
                this.markEmbedded(batch, result.chunks_embedded);
                result.chunks_embedded += batch.length;
                result.batches_processed += 1;
                consecutiveErrors = 0;
                const elapsedSec = (Date.now() - runStart) / 1000;
                const throughput = elapsedSec > 0 ? Math.round(result.chunks_embedded / elapsedSec * 10) / 10 : 0;
                log.info('batch embedded', {
                    batch_size: batch.length,
                    chunks_embedded_total: result.chunks_embedded,
                    batches_processed: result.batches_processed,
                    throughput_chunks_per_sec: throughput,
                    backend: backend.name,
                });
                this.runs.update(runId, {
                    chunks_embedded: result.chunks_embedded,
                    updated_at: Date.now(),
                });
                this.stats.setVectorCount(this.projectPath, this.chunks.countEmbedded(this.projectPath));
                if (this.pauseRequested) {
                    this.runs.update(runId, { status: 'paused', updated_at: Date.now() });
                    result.paused = true;
                    this.resolvePauseWaiters();
                    break;
                }
            }
            catch (err) {
                const ids = batch.map((c) => c.chunk_id);
                this.chunks.markError(ids);
                result.chunks_errored += batch.length;
                result.batches_processed += 1;
                consecutiveErrors++;
                const errorMsg = err instanceof Error ? err.message : String(err);
                const warnings = JSON.parse((this.runs.getById(runId)?.warnings ?? '[]'));
                warnings.push(`batch error: ${errorMsg}`);
                this.runs.update(runId, { warnings: JSON.stringify(warnings), updated_at: Date.now() });
                // DATABASE_LOCKED after all retries → interrupt
                if (isLockError(err)) {
                    log.error('batch failed: DATABASE_LOCKED, interrupting run', { warning_count: result.chunks_errored });
                    this.runs.update(runId, { status: 'interrupted', error: errorMsg, updated_at: Date.now() });
                    result.interrupted = true;
                    this.resolvePauseWaiters();
                    return result;
                }
                if (this.pauseRequested && errorMsg.includes('Embedding cancelled')) {
                    this.runs.update(runId, { status: 'paused', updated_at: Date.now() });
                    result.paused = true;
                    this.resolvePauseWaiters();
                    break;
                }
                log.warn('batch failed', { consecutive: consecutiveErrors, max: maxConsecutiveErrors, error: errorMsg });
                // Too many consecutive failures → attempt backend re-selection
                if (consecutiveErrors >= maxConsecutiveErrors) {
                    log.warn('max consecutive errors reached, attempting backend re-selection via auto');
                    try {
                        backend = await createEmbeddingBackend({ backend: 'auto' });
                        this.activeBackend = backend;
                        result.backend_used = backend.name;
                        consecutiveErrors = 0;
                        log.info('backend re-selected', { new_backend: backend.name });
                    }
                    catch (fallbackErr) {
                        const fbMsg = fallbackErr instanceof Error ? fallbackErr.message : String(fallbackErr);
                        log.error('backend re-selection failed, interrupting run', { error: fbMsg });
                        this.runs.update(runId, { status: 'interrupted', error: fbMsg, updated_at: Date.now() });
                        result.interrupted = true;
                        this.resolvePauseWaiters();
                        return result;
                    }
                }
            }
        }
        if (!result.interrupted && !result.paused) {
            this.runs.update(runId, { status: 'completed', updated_at: Date.now() });
        }
        return result;
    }
    // ── Private helpers ────────────────────────────────────────────────────────
    async enrichBatch(batch, enricher) {
        if (!enricher)
            return batch.map(() => null);
        const results = [];
        for (const chunk of batch) {
            let meta = {};
            try {
                meta = JSON.parse(chunk.ast_metadata ?? '{}');
            }
            catch { /* noop */ }
            const r = await enricher.enrich(chunk.raw_text ?? '', meta);
            if (r)
                this.chunks.setEnrichedText(chunk.chunk_id, r.enriched_text);
            results.push(r);
        }
        return results;
    }
    async embedBatch(batch, enrichResults, backend, opts) {
        const texts = batch.map((chunk, i) => {
            const enriched = enrichResults[i]?.enriched_text;
            return enriched ?? chunk.raw_text ?? '';
        });
        return backend.embed(texts, opts);
    }
    async upsertBatch(table, batch, vectors, enrichResults) {
        // Schema guard before every write batch (spec §5.2)
        assertSchemaVersion(SCHEMA_VERSION);
        const records = batch.map((chunk, i) => {
            const enriched = enrichResults[i];
            const mtimeNs = this.getMtimeNs(chunk.file_path);
            return buildRecord(chunk, vectors[i], enriched, mtimeNs);
        });
        await withLanceDbRetry(async () => {
            await table
                .mergeInsert('chunk_id')
                .whenMatchedUpdateAll()
                .whenNotMatchedInsertAll()
                .execute(records);
        });
    }
    markEmbedded(batch, _prevEmbedded) {
        this.chunks.markEmbedded(batch.map((c) => c.chunk_id));
    }
    getMtimeNs(filePath) {
        if (this.mtimeCache.has(filePath))
            return this.mtimeCache.get(filePath);
        const fp = this.fps.getByPath(this.projectPath, filePath);
        const ns = BigInt(fp?.mtime_ns ?? 0);
        this.mtimeCache.set(filePath, ns);
        return ns;
    }
}
