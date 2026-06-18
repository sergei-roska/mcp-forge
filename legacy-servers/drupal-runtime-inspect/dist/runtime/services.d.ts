import { DrupalClient, type DrupalServiceInfo } from '@agent-forge/drupal-api-client';
export interface ServiceFilterOptions {
    query?: string;
    tag?: string;
    service_ids?: string[];
}
export declare class ServiceAdapter {
    private client;
    constructor(client: DrupalClient);
    listServices(options?: ServiceFilterOptions): Promise<DrupalServiceInfo[]>;
}
//# sourceMappingURL=services.d.ts.map