import { SharedArgsSchema, buildEnvelope } from '@agent-forge/mcp-core';
import { RuntimeResolver } from '../runtime/runtimeResolver.js';
export const inspectVocabulariesTool = (rootDir) => ({
    name: 'inspect_vocabularies',
    description: 'List taxonomy vocabularies.',
    inputSchema: SharedArgsSchema.shape,
    handler: async (args) => {
        const resolver = new RuntimeResolver(rootDir);
        const data = await resolver.inspectVocabularies();
        return buildEnvelope({
            summary: `Found ${data.length} vocabularies.`,
            data: data,
            source: 'runtime',
            verbosity: args.verbosity,
        });
    },
});
//# sourceMappingURL=inspectVocabularies.js.map