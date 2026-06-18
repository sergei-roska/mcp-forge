import { z } from 'zod';
import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { RenderAdapter } from '../render/render.js';
export const traceTemplateResolutionTool = (client) => ({
    name: 'trace_template_resolution',
    description: 'Explain which template would resolve for a theme hook.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        theme_hook: z.string().describe('The theme hook (e.g. node, page, block).'),
    },
    handler: async (args) => {
        const adapter = new RenderAdapter(client);
        const suggestionData = await adapter.getTemplateSuggestions(args.theme_hook, {
            query: args.query,
        });
        return buildEnvelope({
            summary: `Template resolution trace for "${args.theme_hook}".`,
            data: [suggestionData],
            source: 'mixed',
            verbosity: args.verbosity,
            warnings: ['Limited in API-only mode.'],
        });
    },
});
