import { DrupalClient } from '@agent-forge/drupal-api-client';
export declare class ConfigAnalysisAdapter {
    private client;
    private configDir;
    constructor(client: DrupalClient, configDir: string);
    inspectConfig(configName: string, source: 'active' | 'sync' | 'both'): Promise<any>;
    detectDrift(prefix?: string): Promise<{
        mode: string;
        message: string;
        sync_config_count: number;
        prefix: string;
    }>;
    getDependencies(configName: string): Promise<{
        config_name: string;
        dependencies: Record<string, unknown>;
        source: string;
    }>;
}
//# sourceMappingURL=configAnalysis.d.ts.map