export class RenderAdapter {
    client;
    constructor(client) {
        this.client = client;
    }
    async getThemeState() {
        void this.client;
        return {
            mode: 'api-only-limited',
            message: 'Theme state is not exposed by standard public Drupal APIs.',
        };
    }
    async getTemplateSuggestions(themeHook, context = {}) {
        return {
            theme_hook: themeHook,
            suggestions: [],
            mode: 'api-only-limited',
            message: 'Template suggestion resolution is not exposed by standard public Drupal APIs.',
            context,
        };
    }
    async getPreprocessChain(themeHook) {
        return {
            theme_hook: themeHook,
            preprocess_items: [],
            mode: 'api-only-limited',
            message: 'Preprocess chain inspection is not exposed by standard public Drupal APIs.',
        };
    }
    async getRenderArray(targetType, targetId, options = {}) {
        return {
            target_type: targetType,
            target_id: targetId,
            mode: 'api-only-limited',
            message: 'Render array introspection is not exposed by standard public Drupal APIs.',
            options,
        };
    }
}
