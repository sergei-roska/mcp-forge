import { z } from 'zod';
import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { RuntimeResolver } from '../runtime/runtimeResolver.js';
const PaginatedArgsSchema = {
    ...SharedArgsSchema.shape,
    limit: z.number().int().min(1).max(500).optional().describe('Number of items to return.'),
    offset: z.number().int().min(0).optional().describe('Number of items to skip.'),
};
export const inspectEntityTypesTool = (rootDir) => ({
    name: 'inspect_entity_types',
    description: 'List entity type IDs, labels, providers, and high-level capabilities.',
    inputSchema: { ...PaginatedArgsSchema },
    handler: async (args) => {
        const resolver = new RuntimeResolver(rootDir);
        const data = await resolver.inspectEntityTypes({
            query: args.query,
            fields: args.fields,
            limit: args.limit,
            offset: args.offset,
        });
        return buildEnvelope({
            summary: `Found ${data.total} entity types (showing ${data.items.length}).`,
            data: data,
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
//# sourceMappingURL=inspectEntityTypes.js.map