import { z } from 'zod';
import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { ConfigAnalysisAdapter } from '../analysis/configAnalysis.js';
export const detectConfigDriftTool = (client, configDir) => ({
    name: 'detect_config_drift',
    description: 'Find mismatches between active storage and sync storage.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        prefix: z.string().optional().describe('Optional prefix to filter config names.'),
    },
    handler: async (args) => {
        const adapter = new ConfigAnalysisAdapter(client, configDir);
        const data = await adapter.detectDrift(args.prefix);
        return buildEnvelope({
            summary: `Detected drift between active and sync storage.`,
            data: [data],
            source: 'mixed',
            verbosity: args.verbosity,
        });
    },
});
