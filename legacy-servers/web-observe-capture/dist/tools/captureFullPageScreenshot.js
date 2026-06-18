import { z } from 'zod';
import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { captureScreenshot } from '@agent-forge/browser-observer';
export const captureFullPageScreenshotTool = (sessionManager) => ({
    name: 'capture_full_page_screenshot',
    description: 'Capture a full-page screenshot.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        session_id: z.string().describe('The active session ID.'),
    },
    handler: async (args) => {
        const session = sessionManager.getSession(args.session_id);
        if (!session)
            throw new Error(`Session "${args.session_id}" not found.`);
        const screenshot = await captureScreenshot(session.url, { type: 'full_page' });
        return buildEnvelope({
            summary: `Captured full-page screenshot for session "${args.session_id}".`,
            data: [screenshot],
            source: 'browser',
            verbosity: args.verbosity,
        });
    },
});
