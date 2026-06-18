import { createHash } from 'node:crypto';
/**
 * Deterministic chunk identifier.
 * Formula: sha256(project_path|file_path|start_line|end_line|content_hash_prefix)
 * where content_hash_prefix = first 16 hex chars of sha256(raw_text).
 */
export function computeChunkId(params) {
    const { project_path, file_path, start_line, end_line, content_hash } = params;
    const content_hash_prefix = content_hash.slice(0, 16);
    const input = `${project_path}|${file_path}|${start_line}|${end_line}|${content_hash_prefix}`;
    return createHash('sha256').update(input, 'utf8').digest('hex');
}
/** Convenience: hash raw_text, then compute the chunk ID. */
export function computeChunkIdFromText(params) {
    const content_hash = createHash('sha256').update(params.raw_text, 'utf8').digest('hex');
    const chunk_id = computeChunkId({ ...params, content_hash });
    return { chunk_id, content_hash };
}
