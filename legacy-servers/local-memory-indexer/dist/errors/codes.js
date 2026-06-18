export const ErrorCode = {
    DATABASE_LOCKED: 'DATABASE_LOCKED',
    SCHEMA_MISMATCH: 'SCHEMA_MISMATCH',
    PHASE1_PARSE_ERROR: 'PHASE1_PARSE_ERROR',
    EMBEDDING_BACKEND_UNAVAILABLE: 'EMBEDDING_BACKEND_UNAVAILABLE',
    CONCURRENT_INDEXING_REJECTED: 'CONCURRENT_INDEXING_REJECTED',
    PROJECT_PATH_REQUIRED: 'PROJECT_PATH_REQUIRED',
    RUN_NOT_FOUND: 'RUN_NOT_FOUND',
    PATH_TRAVERSAL: 'PATH_TRAVERSAL',
};
export class IndexerError extends Error {
    code;
    details;
    constructor(code, message, details) {
        super(message);
        this.code = code;
        this.details = details;
        this.name = 'IndexerError';
    }
}
