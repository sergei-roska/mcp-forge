import { DrupalClient } from '@agent-forge/drupal-api-client';
export declare class OperationsAdapter {
    private client;
    constructor(client: DrupalClient);
    getWatchdog(filters?: any): Promise<{
        mode: string;
        message: string;
        filters: any;
    }[]>;
    getQueueState(): Promise<{
        mode: string;
        message: string;
    }>;
    getCronState(): Promise<{
        mode: string;
        message: string;
    }>;
    getRuntimeHealth(): Promise<{
        mode: string;
        status: string;
        message: string;
    }>;
    getEnvironmentSummary(): Promise<{
        mode: string;
        message: string;
    }>;
}
//# sourceMappingURL=operations.d.ts.map