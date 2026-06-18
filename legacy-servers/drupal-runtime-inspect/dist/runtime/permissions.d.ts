import { DrupalClient, type DrupalPermissionInfo } from '@agent-forge/drupal-api-client';
export interface PermissionFilterOptions {
    role_id?: string;
    provider?: string;
    query?: string;
}
export declare class PermissionAdapter {
    private client;
    constructor(client: DrupalClient);
    listPermissions(options?: PermissionFilterOptions): Promise<DrupalPermissionInfo[]>;
}
//# sourceMappingURL=permissions.d.ts.map