import { z } from 'zod';
import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { RuntimeResolver } from '../runtime/runtimeResolver.js';
const PaginatedArgsSchema = {
    ...SharedArgsSchema.shape,
    limit: z.number().int().min(1).max(500).optional().describe('Number of items to return.'),
    offset: z.number().int().min(0).optional().describe('Number of items to skip.'),
};
export const inspectRoutesTool = (rootDir) => ({
    name: 'inspect_routes',
    description: 'Search Drupal routes and return compact route metadata.',
    inputSchema: { ...PaginatedArgsSchema },
    handler: async (args) => {
        const resolver = new RuntimeResolver(rootDir);
        const data = await resolver.inspectRoutes({
            query: args.query,
            limit: args.limit,
            offset: args.offset,
        });
        return buildEnvelope({
            summary: `Found ${data.total} routes (showing ${data.items.length}).`,
            data: data,
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
//# sourceMappingURL=inspectRoutes.js.map