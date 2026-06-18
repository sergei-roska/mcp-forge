import { z } from 'zod';
import { buildEnvelope } from '@agent-forge/mcp-core';
import { RuntimeResolver } from '../runtime/runtimeResolver.js';
export const searchRuntimeObjectsTool = (rootDir) => ({
    name: 'search_runtime_objects',
    description: 'Global search across entity types, modules, and routes.',
    inputSchema: {
        query: z.string().describe('Search query string.'),
    },
    handler: async (args) => {
        const resolver = new RuntimeResolver(rootDir);
        const data = await resolver.searchRuntimeObjects(args.query);
        return buildEnvelope({
            summary: `Search results for "${args.query}".`,
            data: data,
            source: 'runtime',
            verbosity: 'normal',
        });
    },
});
//# sourceMappingURL=searchRuntimeObjects.js.map