import { z } from 'zod';
import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
export const closePageSessionTool = (sessionManager) => ({
    name: 'close_page_session',
    description: 'Close an active browser session.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        session_id: z.string().describe('The active session ID.'),
    },
    handler: async (args) => {
        await sessionManager.closeSession(args.session_id);
        return buildEnvelope({
            summary: `Closed session "${args.session_id}".`,
            data: [{ session_id: args.session_id, closed: true }],
            source: 'browser',
            verbosity: args.verbosity,
        });
    },
});
