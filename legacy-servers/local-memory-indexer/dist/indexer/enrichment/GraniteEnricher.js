const PROMPT_TEMPLATE = (meta, code) => `You are a code indexing assistant. Analyze the following ${meta.language ?? 'code'} snippet and respond with exactly two sections:

[SUMMARY]
One sentence describing what this code does.

[TAGS]
Comma-separated technical tags (language, patterns, libraries, key identifiers). Max 10 tags.

[CODE]
${code}`;
const SECTION_SUMMARY = /\[SUMMARY\]\s*([\s\S]*?)(?=\[TAGS\]|\[CODE\]|$)/i;
const SECTION_TAGS = /\[TAGS\]\s*([\s\S]*?)(?=\[CODE\]|$)/i;
/**
 * Optional pre-embedding enrichment via granite4:3b-h (or any Ollama model).
 * Produces a summary + tags that are prepended to the embedding input.
 * If the model is unavailable or the call fails, returns null — caller skips enrichment.
 */
export class GraniteEnricher {
    model;
    baseUrl;
    modelAvailable = null; // null = not yet checked
    constructor(model, baseUrl) {
        this.model = model;
        this.baseUrl = baseUrl;
    }
    async enrich(rawText, astMetadata) {
        if (!(await this.checkAvailable()))
            return null;
        const prompt = PROMPT_TEMPLATE(astMetadata, rawText.slice(0, 2000));
        let responseText;
        try {
            const res = await fetch(`${this.baseUrl}/api/generate`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ model: this.model, prompt, stream: false }),
                signal: AbortSignal.timeout(30_000),
            });
            if (!res.ok)
                return null;
            const json = (await res.json());
            responseText = json.response ?? '';
        }
        catch {
            return null;
        }
        return this.parseResponse(responseText, rawText);
    }
    parseResponse(response, rawText) {
        const summaryMatch = SECTION_SUMMARY.exec(response);
        const tagsMatch = SECTION_TAGS.exec(response);
        const summary = summaryMatch?.[1]?.trim() ?? '';
        const tagsRaw = tagsMatch?.[1]?.trim() ?? '';
        const tags = tagsRaw
            .split(/[,\n]+/)
            .map((t) => t.trim().toLowerCase())
            .filter((t) => t.length > 0 && t.length < 60)
            .slice(0, 10);
        if (!summary && tags.length === 0)
            return null;
        const enriched_text = [
            summary ? `[SUMMARY]\n${summary}` : '',
            tags.length ? `[TAGS]\n${tags.join(', ')}` : '',
            `[CODE]\n${rawText}`,
        ]
            .filter(Boolean)
            .join('\n');
        return { summary, tags, enriched_text };
    }
    async checkAvailable() {
        if (this.modelAvailable !== null)
            return this.modelAvailable;
        try {
            const res = await fetch(`${this.baseUrl}/api/tags`, { signal: AbortSignal.timeout(3000) });
            if (!res.ok) {
                this.modelAvailable = false;
                return false;
            }
            const json = (await res.json());
            this.modelAvailable =
                json.models?.some((m) => m.name === this.model || m.name.startsWith(this.model.split(':')[0])) ?? false;
        }
        catch {
            this.modelAvailable = false;
        }
        return this.modelAvailable;
    }
}
