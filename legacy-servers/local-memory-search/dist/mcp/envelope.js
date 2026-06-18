/** Build a successful, summary-first envelope. */
export function ok(summary, data, opts = {}) {
    return {
        summary,
        data,
        ...(opts.strategy_weights ? { strategy_weights: opts.strategy_weights } : {}),
        ...(opts.pagination ? { pagination: opts.pagination } : {}),
        ...(opts.warnings?.length ? { warnings: opts.warnings } : {}),
        ...(opts.next_steps ? { next_steps: opts.next_steps } : {}),
        source_of_truth: opts.source_of_truth ?? 'local_index',
    };
}
/**
 * Structured non-throwing error envelope. Used only for genuine 4xx-equivalent
 * conditions that are NOT degradable (e.g. CHUNK_NOT_FOUND). Search tools never
 * surface 500-equivalent internal errors to the agent (Spec 08.2 §6).
 */
export function structuredError(code, message, extra = {}) {
    return {
        summary: `${code}: ${message}`,
        data: { error_code: code, message, ...extra },
        source_of_truth: 'none',
    };
}
