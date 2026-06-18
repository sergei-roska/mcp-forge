export class FieldAdapter {
    client;
    constructor(client) {
        this.client = client;
    }
    async listFields(entityTypeId, options = {}) {
        // Standard Drupal JSON:API does not expose field definition metadata directly.
        // Keep API-only behavior and return an empty set instead of calling non-standard endpoints.
        void this.client;
        void entityTypeId;
        void options;
        return [];
    }
}
//# sourceMappingURL=fields.js.map