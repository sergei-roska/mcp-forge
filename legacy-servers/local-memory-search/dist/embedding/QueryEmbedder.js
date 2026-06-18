import { getConfig } from '../config.js';
import { SearchError, ErrorCode } from '../errors/codes.js';
export class QueryEmbedder {
    ollamaBaseUrl;
    embedModel;
    transformersPipeline = null;
    constructor(ollamaBaseUrl = getConfig().ollamaBaseUrl, embedModel = getConfig().embedModel) {
        this.ollamaBaseUrl = ollamaBaseUrl;
        this.embedModel = embedModel;
    }
    /** Encode one query string. Throws EMBEDDING_BACKEND_UNAVAILABLE if no backend works. */
    async embed(query) {
        try {
            const vector = await this.embedViaOllama(query);
            if (vector)
                return { vector, backend: 'ollama' };
        }
        catch {
            /* fall through to transformers */
        }
        try {
            const vector = await this.embedViaTransformers(query);
            if (vector)
                return { vector, backend: 'transformers_js' };
        }
        catch {
            /* fall through to throw */
        }
        throw new SearchError(ErrorCode.EMBEDDING_BACKEND_UNAVAILABLE, 'Query vectorization failed: neither Ollama nor Transformers.js is available.', { ollama_url: this.ollamaBaseUrl, model: this.embedModel });
    }
    async embedViaOllama(query) {
        const res = await fetch(`${this.ollamaBaseUrl}/api/embed`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ model: this.embedModel, input: [query] }),
            signal: AbortSignal.timeout(30000),
        });
        if (!res.ok)
            throw new Error(`Ollama embed failed: ${res.status}`);
        const json = (await res.json());
        const vec = json.embeddings?.[0];
        return Array.isArray(vec) && vec.length > 0 ? vec : null;
    }
    async embedViaTransformers(query) {
        if (!this.transformersPipeline) {
            const modelName = process.env['TRANSFORMERS_MODEL'] ?? 'Xenova/multilingual-e5-large';
            const { pipeline } = await import('@huggingface/transformers');
            this.transformersPipeline = (await pipeline('feature-extraction', modelName, {
                dtype: 'q8',
            }));
        }
        const out = await this.transformersPipeline(query, { pooling: 'mean', normalize: true });
        return Array.from(out.data);
    }
    /** Health probe used by health_check (does not throw). */
    async probe() {
        try {
            const res = await this.embed('healthcheck');
            return { available: true, backend: res.backend };
        }
        catch {
            return { available: false };
        }
    }
}
