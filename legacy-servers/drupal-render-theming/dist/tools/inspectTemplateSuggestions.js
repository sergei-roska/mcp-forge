import { z } from 'zod';
import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { RenderAdapter } from '../render/render.js';
export const inspectTemplateSuggestionsTool = (client) => ({
    name: 'inspect_template_suggestions',
    description: 'Return ordered template suggestions for a requested hook.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        theme_hook: z.string().describe('The theme hook (e.g. node, page, block).'),
    },
    handler: async (args) => {
        const adapter = new RenderAdapter(client);
        const data = await adapter.getTemplateSuggestions(args.theme_hook);
        return buildEnvelope({
            summary: `Template suggestions for "${args.theme_hook}".`,
            data: [data],
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
