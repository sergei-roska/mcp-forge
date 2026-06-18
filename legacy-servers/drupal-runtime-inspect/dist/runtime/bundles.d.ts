import { DrupalClient, type DrupalBundleInfo } from '@agent-forge/drupal-api-client';
export declare class BundleAdapter {
    private client;
    constructor(client: DrupalClient);
    listBundles(entityTypeId: string): Promise<DrupalBundleInfo[]>;
}
//# sourceMappingURL=bundles.d.ts.map