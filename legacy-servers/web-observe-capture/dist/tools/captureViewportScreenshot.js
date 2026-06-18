import { z } from 'zod';
import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { captureScreenshot } from '@agent-forge/browser-observer';
export const captureViewportScreenshotTool = (sessionManager) => ({
    name: 'capture_viewport_screenshot',
    description: 'Capture a viewport screenshot for the active session URL.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        session_id: z.string().describe('The active session ID.'),
    },
    handler: async (args) => {
        const session = sessionManager.getSession(args.session_id);
        if (!session)
            throw new Error(`Session "${args.session_id}" not found.`);
        const screenshot = await captureScreenshot(session.url, { type: 'viewport' });
        return buildEnvelope({
            summary: `Captured viewport screenshot for session "${args.session_id}".`,
            data: [screenshot],
            source: 'browser',
            verbosity: args.verbosity,
        });
    },
});
