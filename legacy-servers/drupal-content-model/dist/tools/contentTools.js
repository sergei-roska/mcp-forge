import { z } from 'zod';
import { buildEnvelope, SharedArgsSchema } from '@agent-forge/mcp-core';
import { ContentModelResolver } from '../runtime/contentModelResolver.js';
export const inspectContentTypesTool = (rootDir) => ({
    name: 'inspect_content_types',
    description: 'Summarize node bundles and editorial settings.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        bundle: z.string().optional().describe('Optional node bundle to filter by.'),
    },
    handler: async (args) => {
        const resolver = new ContentModelResolver(rootDir);
        const data = await resolver.inspectContentTypes({
            bundle: args.bundle,
            limit: args.limit,
            offset: args.offset,
        });
        return buildEnvelope({
            summary: `Found ${data.total} content types.`,
            data: data.items,
            source: 'runtime',
            total: data.total,
            limit: args.limit,
        });
    },
});
export const inspectMediaTypesTool = (rootDir) => ({
    name: 'inspect_media_types',
    description: 'Summarize media bundles and source plugins.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        bundle: z.string().optional().describe('Optional media bundle to filter by.'),
    },
    handler: async (args) => {
        const resolver = new ContentModelResolver(rootDir);
        const data = await resolver.inspectMediaTypes({
            bundle: args.bundle,
            limit: args.limit,
            offset: args.offset,
        });
        return buildEnvelope({
            summary: `Found ${data.total} media types.`,
            data: data.items,
            source: 'runtime',
            total: data.total,
            limit: args.limit,
        });
    },
});
export const inspectTaxonomyModelsTool = (rootDir) => ({
    name: 'inspect_taxonomy_models',
    description: 'Summarize vocabularies and term architecture.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        vocabulary: z.string().optional().describe('Optional vocabulary to filter by.'),
    },
    handler: async (args) => {
        const resolver = new ContentModelResolver(rootDir);
        const data = await resolver.inspectTaxonomyModels({
            bundle: args.vocabulary,
            limit: args.limit,
            offset: args.offset,
        });
        return buildEnvelope({
            summary: `Found ${data.total} vocabularies.`,
            data: data.items,
            source: 'runtime',
            total: data.total,
            limit: args.limit,
        });
    },
});
export const inspectFieldUsageTool = (rootDir) => ({
    name: 'inspect_field_usage',
    description: 'Query field usage across bundles with pagination.',
    inputSchema: {
        ...SharedArgsSchema.shape,
        entity_type_id: z.string().describe('Target entity type (e.g. node, media).'),
        bundle: z.string().optional().describe('Filter by bundle.'),
    },
    handler: async (args) => {
        const resolver = new ContentModelResolver(rootDir);
        const data = await resolver.inspectFieldUsage(args.entity_type_id, {
            bundle: args.bundle,
            query: args.query,
            limit: args.limit,
            offset: args.offset,
        });
        return buildEnvelope({
            summary: `Field usage for ${args.entity_type_id}.`,
            data: data.items,
            source: 'runtime',
            total: data.total,
            limit: args.limit,
        });
    },
});
export const inspectReferenceGraphTool = (rootDir) => ({
    name: 'inspect_reference_graph',
    description: 'Show entity reference edges between bundles (CLEANED).',
    inputSchema: {
        entity_type_id: z.string().describe('Source entity type ID.'),
        bundle: z.string().optional().describe('Optional source bundle.'),
    },
    handler: async (args) => {
        const resolver = new ContentModelResolver(rootDir);
        const data = await resolver.inspectReferenceGraph(args.entity_type_id, args.bundle);
        return buildEnvelope({
            summary: `Reference graph for ${args.entity_type_id}.`,
            data: data.items,
            source: 'runtime',
        });
    },
});
export const summarizeEditorialModelTool = (rootDir) => ({
    name: 'summarize_editorial_model',
    description: 'Produce a narrative summary of the content model (BOUNDED).',
    inputSchema: {
        entity_type_id: z.string().describe('Domain (node, media, taxonomy).'),
        bundle: z.string().optional().describe('Focus on a specific bundle.'),
    },
    handler: async (args) => {
        const resolver = new ContentModelResolver(rootDir);
        const data = await resolver.summarizeEditorialModel(args.entity_type_id, args.bundle);
        return buildEnvelope({
            summary: `Editorial model summary for ${args.entity_type_id}.`,
            data: [data],
            source: 'runtime',
        });
    },
});
export const inspectDisplayModesTool = (rootDir) => ({
    name: 'inspect_display_modes',
    description: 'Summarize view mode and form mode usage.',
    inputSchema: {
        entity_type_id: z.string().describe('Entity type ID.'),
        bundle: z.string().optional().describe('Filter by bundle.'),
    },
    handler: async (args) => {
        const resolver = new ContentModelResolver(rootDir);
        const data = await resolver.inspectDisplayModes(args.entity_type_id, args.bundle);
        return buildEnvelope({
            summary: `Display modes for ${args.entity_type_id}.`,
            data: [data],
            source: 'runtime',
        });
    },
});
export const inspectRevisioningTool = (rootDir) => ({
    name: 'inspect_revisioning',
    description: 'Explain revisioning defaults and UI implications.',
    inputSchema: {
        entity_type_id: z.string().describe('Entity type ID.'),
        bundle: z.string().optional().describe('Filter by bundle.'),
    },
    handler: async (args) => {
        const resolver = new ContentModelResolver(rootDir);
        const data = await resolver.inspectRevisioning(args.entity_type_id, args.bundle);
        return buildEnvelope({
            summary: `Revisioning info for ${args.entity_type_id}.`,
            data: [data],
            source: 'runtime',
        });
    },
});
export const inspectTranslationTool = (rootDir) => ({
    name: 'inspect_translation',
    description: 'Summarize translatability at entity and bundle levels.',
    inputSchema: {
        entity_type_id: z.string().describe('Entity type ID.'),
        bundle: z.string().optional().describe('Filter by bundle.'),
    },
    handler: async (args) => {
        const resolver = new ContentModelResolver(rootDir);
        const data = await resolver.inspectTranslation(args.entity_type_id, args.bundle);
        return buildEnvelope({
            summary: `Translation status for ${args.entity_type_id}.`,
            data: [data],
            source: 'runtime',
        });
    },
});
export const inspectModerationTool = (rootDir) => ({
    name: 'inspect_moderation',
    description: 'Map bundles to content moderation workflows.',
    inputSchema: {
        entity_type_id: z.string().describe('Entity type ID.'),
        bundle: z.string().optional().describe('Filter by bundle.'),
    },
    handler: async (args) => {
        const resolver = new ContentModelResolver(rootDir);
        const data = await resolver.inspectModeration(args.entity_type_id, args.bundle);
        return buildEnvelope({
            summary: `Moderation info for ${args.entity_type_id}.`,
            data: [data],
            source: 'runtime',
        });
    },
});
