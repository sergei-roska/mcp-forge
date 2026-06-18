import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { OperationsAdapter } from '../ops/operations.js';
export const debugRuntimeHealthTool = (client) => ({
    name: 'debug_runtime_health',
    description: 'Return a compact operational health summary.',
    inputSchema: SharedArgsSchema.shape,
    handler: async (args) => {
        const adapter = new OperationsAdapter(client);
        const data = await adapter.getRuntimeHealth();
        return buildEnvelope({
            summary: `Operational health summary.`,
            data: [data],
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
