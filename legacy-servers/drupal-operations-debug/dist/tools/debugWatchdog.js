import { z } from 'zod';
import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { OperationsAdapter } from '../ops/operations.js';
export const debugWatchdogTool = (client) => ({
    name: 'debug_watchdog',
    description: 'Retrieve bounded slices of log entries with filters.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        type: z.string().optional().describe('Filter by log type.'),
        severity: z.string().optional().describe('Filter by severity level.'),
    },
    handler: async (args) => {
        const adapter = new OperationsAdapter(client);
        const data = await adapter.getWatchdog({
            type: args.type,
            severity: args.severity,
            query: args.query,
        });
        return buildEnvelope({
            summary: `Found watchdog entries.`,
            data: data,
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
