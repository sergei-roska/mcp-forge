import { DrupalClient } from '@agent-forge/drupal-api-client';
export declare class RenderAdapter {
    private client;
    constructor(client: DrupalClient);
    getThemeState(): Promise<{
        mode: string;
        message: string;
    }>;
    getTemplateSuggestions(themeHook: string, context?: any): Promise<{
        theme_hook: string;
        suggestions: never[];
        mode: string;
        message: string;
        context: any;
    }>;
    getPreprocessChain(themeHook: string): Promise<{
        theme_hook: string;
        preprocess_items: never[];
        mode: string;
        message: string;
    }>;
    getRenderArray(targetType: string, targetId: string, options?: any): Promise<{
        target_type: string;
        target_id: string;
        mode: string;
        message: string;
        options: any;
    }>;
}
//# sourceMappingURL=render.d.ts.map