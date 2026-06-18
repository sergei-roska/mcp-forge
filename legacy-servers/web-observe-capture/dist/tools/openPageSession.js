import { z } from 'zod';
import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
export const openPageSessionTool = (sessionManager) => ({
    name: 'open_page_session',
    description: 'Create or reuse a browser session for a URL.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        url: z.string().url().describe('The URL to open.'),
    },
    handler: async (args) => {
        const session = await sessionManager.createSession(args.url);
        return buildEnvelope({
            summary: `Opened session for "${args.url}".`,
            data: [{ session_id: session.id, url: session.url }],
            source: 'browser',
            verbosity: args.verbosity,
        });
    },
});
