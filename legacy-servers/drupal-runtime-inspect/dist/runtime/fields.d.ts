import { DrupalClient, type DrupalFieldDefinition } from '@agent-forge/drupal-api-client';
export interface FieldFilterOptions {
    bundle?: string;
    field_type?: string;
}
export declare class FieldAdapter {
    private client;
    constructor(client: DrupalClient);
    listFields(entityTypeId: string, options?: FieldFilterOptions): Promise<DrupalFieldDefinition[]>;
}
//# sourceMappingURL=fields.d.ts.map