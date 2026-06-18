export class ModuleAdapter {
    client;
    constructor(client) {
        this.client = client;
    }
    async listModules(options = {}) {
        // Standard Drupal APIs do not expose enabled module inventory in a stable public endpoint.
        void this.client;
        void options;
        return [];
    }
}
//# sourceMappingURL=modules.js.map