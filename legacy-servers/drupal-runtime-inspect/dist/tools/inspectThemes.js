import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { RuntimeResolver } from '../runtime/runtimeResolver.js';
export const inspectThemesTool = (rootDir) => ({
    name: 'inspect_themes',
    description: 'List installed themes and identify the active default/admin theme.',
    inputSchema: SharedArgsSchema.shape,
    handler: async (args) => {
        const resolver = new RuntimeResolver(rootDir);
        const data = await resolver.inspectThemes();
        return buildEnvelope({
            summary: `Found ${data.length} installed themes.`,
            data: data,
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
//# sourceMappingURL=inspectThemes.js.map