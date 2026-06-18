import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { RuntimeResolver } from '../runtime/runtimeResolver.js';
export const inspectPermissionsTool = (rootDir) => ({
    name: 'inspect_permissions',
    description: 'List user permissions and their providers.',
    inputSchema: SharedArgsSchema.shape,
    handler: async (args) => {
        const resolver = new RuntimeResolver(rootDir);
        const data = await resolver.inspectPermissions(args.query);
        return buildEnvelope({
            summary: `Found ${data.length} permissions matching query.`,
            data: data,
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
//# sourceMappingURL=inspectPermissions.js.map