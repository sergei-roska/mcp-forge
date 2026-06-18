export interface ContentFilterArgs {
    query?: string;
    limit?: number;
    offset?: number;
    bundle?: string;
}
export declare class ContentModelResolver {
    private runner;
    constructor(rootDir: string);
    inspectContentTypes(bundle?: string): Promise<any>;
    inspectMediaTypes(bundle?: string): Promise<any>;
    inspectTaxonomyModels(vocabulary?: string): Promise<any>;
    inspectFieldUsage(entityTypeId: string, args?: ContentFilterArgs): Promise<any>;
    inspectReferenceGraph(entityTypeId: string, bundle?: string): Promise<any>;
    inspectDisplayModes(entityTypeId: string, bundle?: string): Promise<any>;
    inspectRevisioning(entityTypeId: string, bundle?: string): Promise<any>;
    inspectTranslation(entityTypeId: string, bundle?: string): Promise<any>;
    inspectModeration(entityTypeId: string, bundle?: string): Promise<any>;
    summarizeEditorialModel(entityTypeId: string, bundle?: string): Promise<{
        domain: string;
        bundle: string;
        bundles_count: any;
        reference_edges: any;
        moderation: any;
        top_references: any;
    }>;
}
//# sourceMappingURL=contentModelResolver.d.ts.map