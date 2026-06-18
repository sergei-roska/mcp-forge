export class EntityTypeAdapter {
    client;
    constructor(client) {
        this.client = client;
    }
    async listEntityTypes() {
        const resourceTypes = await this.client.listJsonApiResourceTypes();
        const byEntity = new Map();
        for (const type of resourceTypes) {
            const [entityTypeId] = type.split('--');
            if (!entityTypeId)
                continue;
            if (byEntity.has(entityTypeId))
                continue;
            byEntity.set(entityTypeId, {
                entity_type_id: entityTypeId,
                label: entityTypeId,
                provider: 'jsonapi',
                bundle_entity_type: null,
                revisionable: false,
                translatable: false,
            });
        }
        return [...byEntity.values()].sort((a, b) => a.entity_type_id.localeCompare(b.entity_type_id));
    }
}
//# sourceMappingURL=entityTypes.js.map