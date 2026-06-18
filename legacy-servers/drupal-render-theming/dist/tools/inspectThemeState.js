import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { RenderAdapter } from '../render/render.js';
export const inspectThemeStateTool = (client) => ({
    name: 'inspect_theme_state',
    description: 'Summarize active theme, admin theme, and base theme chain.',
    inputSchema: SharedArgsSchema.shape,
    handler: async (args) => {
        const adapter = new RenderAdapter(client);
        const data = await adapter.getThemeState();
        return buildEnvelope({
            summary: `Active theme state summary.`,
            data: [data],
            source: 'mixed',
            verbosity: args.verbosity,
        });
    },
});
