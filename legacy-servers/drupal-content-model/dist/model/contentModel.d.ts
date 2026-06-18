import { DrupalClient } from '@agent-forge/drupal-api-client';
export interface ContentTypeSummary {
    bundle: string;
    label: string;
    description: string;
    revisionable: boolean;
    preview_mode: string;
    workflow: string | null;
}
export declare class ContentModelAdapter {
    private client;
    constructor(client: DrupalClient);
    listContentTypes(): Promise<ContentTypeSummary[]>;
    listMediaTypes(): Promise<any[]>;
    listTaxonomyModels(): Promise<any[]>;
    getFieldUsage(entityTypeId: string, bundle?: string): Promise<any[]>;
    getReferenceGraph(entityTypeId: string, bundle?: string): Promise<any[]>;
}
//# sourceMappingURL=contentModel.d.ts.map