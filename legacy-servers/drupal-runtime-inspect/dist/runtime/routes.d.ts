import { DrupalClient, type DrupalRouteInfo } from '@agent-forge/drupal-api-client';
export interface RouteFilterOptions {
    query?: string;
    path_prefix?: string;
    controller_contains?: string;
    permission?: string;
}
export declare class RouteAdapter {
    private client;
    constructor(client: DrupalClient);
    listRoutes(options?: RouteFilterOptions): Promise<DrupalRouteInfo[]>;
}
//# sourceMappingURL=routes.d.ts.map