export class BundleAdapter {
    client;
    constructor(client) {
        this.client = client;
    }
    async listBundles(entityTypeId) {
        const resourceTypes = await this.client.listJsonApiResourceTypes();
        return resourceTypes
            .map((type) => {
            const [entityType, bundle] = type.split('--');
            if (entityType !== entityTypeId || !bundle)
                return null;
            return {
                entity_type_id: entityType,
                bundle,
                label: bundle,
                description: `Discovered from JSON:API resource type "${type}".`,
            };
        })
            .filter((item) => item !== null)
            .sort((a, b) => a.bundle.localeCompare(b.bundle));
    }
}
//# sourceMappingURL=bundles.js.map