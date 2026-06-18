import { DrupalClient, type DrupalThemeInfo } from '@agent-forge/drupal-api-client';
export declare class ThemeAdapter {
    private client;
    constructor(client: DrupalClient);
    listThemes(): Promise<DrupalThemeInfo[]>;
}
//# sourceMappingURL=themes.d.ts.map