import { DrupalClient, type DrupalEntityTypeInfo } from '@agent-forge/drupal-api-client';
export declare class EntityTypeAdapter {
    private client;
    constructor(client: DrupalClient);
    listEntityTypes(): Promise<DrupalEntityTypeInfo[]>;
}
//# sourceMappingURL=entityTypes.d.ts.map