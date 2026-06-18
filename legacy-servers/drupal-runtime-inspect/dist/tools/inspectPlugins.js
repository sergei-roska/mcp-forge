import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { RuntimeResolver } from '../runtime/runtimeResolver.js';
export const inspectPluginsTool = (rootDir) => ({
    name: 'inspect_plugins',
    description: 'List plugin types and definitions.',
    inputSchema: SharedArgsSchema.shape,
    handler: async (args) => {
        const resolver = new RuntimeResolver(rootDir);
        const data = await resolver.inspectPlugins(args.query);
        return buildEnvelope({
            summary: `Found ${data.items.length} plugins.`,
            data: data,
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
//# sourceMappingURL=inspectPlugins.js.map