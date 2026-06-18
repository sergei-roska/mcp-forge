import { DrupalClient, type DrupalMenuInfo } from '@agent-forge/drupal-api-client';
export declare class MenuAdapter {
    private client;
    constructor(client: DrupalClient);
    listMenus(): Promise<DrupalMenuInfo[]>;
}
//# sourceMappingURL=menus.d.ts.map