import { z } from 'zod';
import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { RuntimeResolver } from '../runtime/runtimeResolver.js';
export const inspectBundlesTool = (rootDir) => ({
    name: 'inspect_bundles',
    description: 'List bundles for a given entity type.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        entity_type_id: z.string().describe('The entity type ID (e.g. node, taxonomy_term).'),
    },
    handler: async (args) => {
        const resolver = new RuntimeResolver(rootDir);
        const data = await resolver.inspectBundles(args.entity_type_id);
        return buildEnvelope({
            summary: `Found ${data.length} bundles for entity type "${args.entity_type_id}".`,
            data: data,
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
//# sourceMappingURL=inspectBundles.js.map