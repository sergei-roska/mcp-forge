import { DrupalClient, type DrupalModuleInfo } from '@agent-forge/drupal-api-client';
export interface ModuleFilterOptions {
    package?: string;
    status?: boolean;
}
export declare class ModuleAdapter {
    private client;
    constructor(client: DrupalClient);
    listModules(options?: ModuleFilterOptions): Promise<DrupalModuleInfo[]>;
}
//# sourceMappingURL=modules.d.ts.map