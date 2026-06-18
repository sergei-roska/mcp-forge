import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { OperationsAdapter } from '../ops/operations.js';
export const debugEnvironmentSummaryTool = (client) => ({
    name: 'debug_environment_summary',
    description: 'Return safe environment diagnostics summary.',
    inputSchema: SharedArgsSchema.shape,
    handler: async (args) => {
        const adapter = new OperationsAdapter(client);
        const data = await adapter.getEnvironmentSummary();
        return buildEnvelope({
            summary: 'Environment diagnostics summary.',
            data: [data],
            source: 'runtime',
            verbosity: args.verbosity,
            warnings: ['Limited in API-only mode.'],
        });
    },
});
