export class IndexRunsRepo {
    db;
    constructor(db) {
        this.db = db;
    }
    create(run) {
        const row = {
            phase: null,
            status: null,
            started_at: null,
            updated_at: null,
            files_discovered: 0,
            files_parsed: 0,
            chunks_created: 0,
            chunks_updated: 0,
            chunks_embedded: 0,
            chunks_total_pending: 0,
            warnings: null,
            error: null,
            backend_used: null,
            schema_version: null,
            ...run,
        };
        this.db
            .prepare(`INSERT INTO index_runs
          (run_id, project_path, phase, status, started_at, updated_at,
           files_discovered, files_parsed, chunks_created, chunks_updated,
           chunks_embedded, chunks_total_pending, warnings, error, backend_used, schema_version)
         VALUES
          (@run_id, @project_path, @phase, @status, @started_at, @updated_at,
           @files_discovered, @files_parsed, @chunks_created, @chunks_updated,
           @chunks_embedded, @chunks_total_pending, @warnings, @error, @backend_used, @schema_version)`)
            .run(row);
    }
    update(runId, fields) {
        const entries = Object.entries(fields);
        if (entries.length === 0)
            return;
        const set = entries.map(([k]) => `${k} = @${k}`).join(', ');
        this.db
            .prepare(`UPDATE index_runs SET ${set} WHERE run_id = @run_id`)
            .run({ ...fields, run_id: runId });
    }
    getById(runId) {
        return this.db
            .prepare('SELECT * FROM index_runs WHERE run_id = ?')
            .get(runId);
    }
    getMostRecent(projectPath) {
        return this.db
            .prepare('SELECT * FROM index_runs WHERE project_path = ? ORDER BY started_at DESC LIMIT 1')
            .get(projectPath);
    }
    getActiveRun(projectPath) {
        return this.db
            .prepare(`SELECT * FROM index_runs WHERE project_path = ? AND status = 'running' ORDER BY started_at DESC LIMIT 1`)
            .get(projectPath);
    }
}
