import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { ContentModelAdapter } from '../model/contentModel.js';
export const inspectTaxonomyModelsTool = (client) => ({
    name: 'inspect_taxonomy_models',
    description: 'Summarize taxonomy vocabularies and model shape.',
    inputSchema: SharedArgsSchema.shape,
    handler: async (args) => {
        const adapter = new ContentModelAdapter(client);
        const data = await adapter.listTaxonomyModels();
        return buildEnvelope({
            summary: `Found ${data.length} taxonomy models.`,
            data,
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
