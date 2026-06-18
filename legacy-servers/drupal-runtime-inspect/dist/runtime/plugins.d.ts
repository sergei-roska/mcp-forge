import { DrupalClient, type DrupalPluginInfo } from '@agent-forge/drupal-api-client';
export interface PluginFilterOptions {
    query?: string;
    provider?: string;
}
export declare class PluginAdapter {
    private client;
    constructor(client: DrupalClient);
    listPlugins(pluginType: string, options?: PluginFilterOptions): Promise<DrupalPluginInfo[]>;
}
//# sourceMappingURL=plugins.d.ts.map