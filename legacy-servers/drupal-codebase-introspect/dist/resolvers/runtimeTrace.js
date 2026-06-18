export class RuntimeTraceResolver {
    controllers;
    services;
    hooks;
    preprocess;
    plugins;
    forms;
    events;
    constructor(controllers, services, hooks, preprocess, plugins, forms, events) {
        this.controllers = controllers;
        this.services = services;
        this.hooks = hooks;
        this.preprocess = preprocess;
        this.plugins = plugins;
        this.forms = forms;
        this.events = events;
    }
    async trace(domain, identifier, secondaryIdentifier, limit = 5) {
        let candidates = [];
        switch (domain) {
            case 'route':
                candidates = await this.controllers.findHandlers(identifier);
                break;
            case 'service':
                candidates = await this.services.findDefinitions(identifier);
                break;
            case 'hook':
                candidates = await this.hooks.findImplementations(identifier);
                break;
            case 'preprocess':
                candidates = await this.preprocess.findFunctions(identifier, secondaryIdentifier);
                break;
            case 'plugin':
                candidates = await this.plugins.findClasses(secondaryIdentifier, identifier);
                break;
            case 'form_class':
                candidates = await this.forms.findClasses(identifier);
                break;
            default:
                // Generic fallback search over multiple domains
                candidates = [
                    ...(await this.controllers.findHandlers(identifier)),
                    ...(await this.services.findDefinitions(identifier)),
                    ...(await this.hooks.findImplementations(identifier)),
                    ...(await this.plugins.findClasses(undefined, identifier)),
                ];
                break;
        }
        // Rank candidates by confidence and sort
        const ranked = candidates
            .map(c => ({ ...c, confidence: c.confidence || 0.5 }))
            .sort((a, b) => b.confidence - a.confidence);
        return ranked.slice(0, limit);
    }
}
