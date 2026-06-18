import { z } from 'zod';
import { buildEnvelope } from '@agent-forge/mcp-core';
import { ConfigResolver } from '../runtime/configResolver.js';
export const inspectConfigObjectTool = (rootDir) => ({
    name: 'inspect_config_object',
    description: 'Read one config object from active or sync storage with optional override analysis.',
    inputSchema: {
        config_name: z.string().describe('Full config name (e.g. system.site, node.type.article).'),
        source: z.enum(['active', 'sync', 'both']).default('active'),
        include_overrides: z.boolean().default(true).describe('Include configuration overrides from settings.php (Active only).'),
    },
    handler: async (args) => {
        const resolver = new ConfigResolver(rootDir);
        const data = await resolver.inspectConfigObject(args.config_name, args.source, args.include_overrides);
        return buildEnvelope({
            summary: `Config [${args.config_name}] from source: ${args.source}. ${args.include_overrides ? '(Overrides included)' : '(Raw only)'}`,
            data: [data],
            source: args.source === 'sync' ? 'config_sync' : 'runtime',
        });
    },
});
export const diffActiveVsSyncTool = (rootDir) => ({
    name: 'diff_active_vs_sync',
    description: 'Compare active and sync config for a named object or filtered set.',
    inputSchema: {
        config_name: z.string().describe('Target config name.'),
    },
    handler: async (args) => {
        const resolver = new ConfigResolver(rootDir);
        const data = await resolver.diffActiveVsSync(args.config_name);
        return buildEnvelope({
            summary: `Diff for ${args.config_name}. Status: ${data.status}.`,
            data: [data],
            source: 'mixed',
        });
    },
});
export const traceConfigDependenciesTool = (rootDir) => ({
    name: 'trace_config_dependencies',
    description: 'Explain direct and bounded transitive dependencies for a config object.',
    inputSchema: {
        config_name: z.string().describe('Config name to trace.'),
    },
    handler: async (args) => {
        const resolver = new ConfigResolver(rootDir);
        const data = await resolver.traceConfigDependencies(args.config_name);
        return buildEnvelope({
            summary: `Dependency trace for ${args.config_name}.`,
            data: [data],
            source: 'runtime',
        });
    },
});
export const findConfigOwnerTool = (rootDir) => ({
    name: 'find_config_owner',
    description: 'Identify which module or profile provides a config object.',
    inputSchema: {
        config_name: z.string().describe('Full config name to trace ownership for.'),
    },
    handler: async (args) => {
        const resolver = new ConfigResolver(rootDir);
        const data = await resolver.findConfigOwner(args.config_name);
        return buildEnvelope({
            summary: `Owner detected for ${args.config_name}.`,
            data: [data],
            source: 'codebase',
        });
    },
});
export const detectConfigDriftTool = (rootDir) => ({
    name: 'detect_config_drift',
    description: 'Find mismatches between active storage and sync storage.',
    inputSchema: {
        prefix: z.string().optional().describe('Optional prefix to filter.'),
    },
    handler: async (args) => {
        const resolver = new ConfigResolver(rootDir);
        const data = await resolver.detectConfigDrift(args.prefix);
        return buildEnvelope({
            summary: `Found ${data.drift_count} drifting config objects.`,
            data: data.items,
            source: 'mixed',
        });
    },
});
export const analyzeConfigImpactTool = (rootDir) => ({
    name: 'analyze_config_impact',
    description: 'Estimate deployment impact for a config object or diff set.',
    inputSchema: {
        config_name: z.string().describe('Config object to analyze impact for.'),
    },
    handler: async (args) => {
        const resolver = new ConfigResolver(rootDir);
        const diff = await resolver.diffActiveVsSync(args.config_name);
        return buildEnvelope({
            summary: `Impact analysis for ${args.config_name}. Risk: ${diff.risk_level}.`,
            data: [diff],
            source: 'mixed',
        });
    },
});
export const inspectConfigSplitStateTool = (rootDir) => ({
    name: 'inspect_config_split_state',
    description: 'Summarize enabled Config Splits and their inclusion patterns.',
    inputSchema: {},
    handler: async (args) => {
        const resolver = new ConfigResolver(rootDir);
        const data = await resolver.inspectConfigSplitState();
        return buildEnvelope({
            summary: `Found ${data.splits.length} configuration splits.`,
            data: data.splits,
            source: 'runtime',
        });
    },
});
export const inspectRecipeStateTool = (rootDir) => ({
    name: 'inspect_recipe_state',
    description: 'Summarize Drupal Recipe states and managed configurations.',
    inputSchema: {
        recipe_name: z.string().optional().describe('Filter by recipe name.'),
    },
    handler: async (args) => {
        const resolver = new ConfigResolver(rootDir);
        const data = await resolver.inspectRecipeState(args.recipe_name);
        return buildEnvelope({
            summary: `Recipe state for ${args.recipe_name || 'all'}.`,
            data: [data],
            source: 'mixed',
        });
    },
});
export const summarizeDeploymentRiskTool = (rootDir) => ({
    name: 'summarize_deployment_risk',
    description: 'Produce a high-level narrative risk summary of the current config delta.',
    inputSchema: {},
    handler: async (args) => {
        const resolver = new ConfigResolver(rootDir);
        const data = await resolver.summarizeDeploymentRisk();
        return buildEnvelope({
            summary: `Deployment Risk Analysis: ${data.drift_count} items. High risk: ${data.high_risk_items.length}.`,
            data: [data],
            source: 'mixed',
        });
    },
});
