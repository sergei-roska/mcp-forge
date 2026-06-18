import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { ContentModelAdapter } from '../model/contentModel.js';
export const inspectContentTypesTool = (client) => ({
    name: 'inspect_content_types',
    description: 'Summarize node bundles and editorial settings.',
    inputSchema: SharedArgsSchema.shape,
    handler: async (args) => {
        const adapter = new ContentModelAdapter(client);
        const data = await adapter.listContentTypes();
        return buildEnvelope({
            summary: `Found ${data.length} content types.`,
            data: data,
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
