/**
 * Structured JSON logger — writes to stderr (stdout is reserved for MCP stdio transport).
 *
 * Every line is a JSON object with at minimum { ts, level, msg }.
 * Search pipeline fields (Spec 08.2 §6 Observability):
 *   { run_id, project_path, tool, step, duration_ms, mode, result_count, warnings_count }
 */
const LOG_LEVEL_RANK = { debug: 0, info: 1, warn: 2, error: 3 };
function envLevel() {
    const v = process.env['LOG_LEVEL']?.toLowerCase();
    if (v === 'debug' || v === 'info' || v === 'warn' || v === 'error')
        return v;
    return 'info';
}
let minLevel = envLevel();
/** Override the minimum log level at runtime (used in tests). */
export function setLogLevel(level) {
    minLevel = level;
}
export class Logger {
    ctx;
    constructor(ctx = {}) {
        this.ctx = ctx;
    }
    /** Return a child logger with additional context merged in. */
    child(ctx) {
        return new Logger({ ...this.ctx, ...ctx });
    }
    debug(msg, ctx) { this._emit('debug', msg, ctx); }
    info(msg, ctx) { this._emit('info', msg, ctx); }
    warn(msg, ctx) { this._emit('warn', msg, ctx); }
    error(msg, ctx) { this._emit('error', msg, ctx); }
    _emit(level, msg, ctx) {
        if (LOG_LEVEL_RANK[level] < LOG_LEVEL_RANK[minLevel])
            return;
        const entry = {
            ts: new Date().toISOString(),
            level,
            ...this.ctx,
            ...ctx,
            msg,
        };
        process.stderr.write(JSON.stringify(entry) + '\n');
    }
}
/** Process-wide root logger. Use `.child({run_id, tool})` for scoped loggers. */
export const rootLogger = new Logger();
