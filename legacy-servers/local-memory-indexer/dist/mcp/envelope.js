export function ok(summary, data, warnings) {
    return { summary, data, ...(warnings?.length ? { warnings } : {}), source_of_truth: 'local_index' };
}
export function err(code, message, details) {
    return {
        summary: `Error: ${message}`,
        data: { error_code: code, message, ...details },
        source_of_truth: 'local_index',
    };
}
