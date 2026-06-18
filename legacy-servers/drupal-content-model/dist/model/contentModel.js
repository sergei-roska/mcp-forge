export class ContentModelAdapter {
    client;
    constructor(client) {
        this.client = client;
    }
    async listContentTypes() {
        const resourceTypes = await this.client.listJsonApiResourceTypes();
        return resourceTypes
            .filter((type) => type.startsWith('node--'))
            .map((type) => {
            const [, bundle] = type.split('--');
            return {
                bundle: bundle ?? type,
                label: bundle ?? type,
                description: `Discovered from JSON:API resource type "${type}".`,
                revisionable: false,
                preview_mode: '0',
                workflow: null,
            };
        })
            .sort((a, b) => a.bundle.localeCompare(b.bundle));
    }
    async listMediaTypes() {
        const resourceTypes = await this.client.listJsonApiResourceTypes();
        return resourceTypes
            .filter((type) => type.startsWith('media--'))
            .map((type) => {
            const [, bundle] = type.split('--');
            return {
                bundle: bundle ?? type,
                label: bundle ?? type,
                source_plugin: 'unknown',
                revisionable: false,
                translatable: false,
            };
        });
    }
    async listTaxonomyModels() {
        const resourceTypes = await this.client.listJsonApiResourceTypes();
        return resourceTypes
            .filter((type) => type.startsWith('taxonomy_term--'))
            .map((type) => {
            const [, vocabulary] = type.split('--');
            return {
                vocabulary: vocabulary ?? type,
                label: vocabulary ?? type,
                term_count: 0,
                reference_field_count: 0,
            };
        });
    }
    async getFieldUsage(entityTypeId, bundle) {
        const targetType = bundle ? `${entityTypeId}--${bundle}` : undefined;
        const resourceTypes = await this.client.listJsonApiResourceTypes();
        const firstType = targetType && resourceTypes.includes(targetType) ? targetType : resourceTypes.find((t) => t.startsWith(`${entityTypeId}--`));
        if (!firstType)
            return [];
        const sample = await this.client.getJsonApiCollection(firstType, { 'page[limit]': '1' });
        const first = Array.isArray(sample.data) ? sample.data[0] : sample.data;
        if (!first)
            return [];
        const attributeKeys = Object.keys(first.attributes ?? {});
        const relationshipKeys = Object.keys(first.relationships ?? {});
        return [
            ...attributeKeys.map((fieldName) => ({
                field_name: fieldName,
                field_type: 'attribute',
                bundles: [firstType.split('--')[1]],
            })),
            ...relationshipKeys.map((fieldName) => ({
                field_name: fieldName,
                field_type: 'relationship',
                bundles: [firstType.split('--')[1]],
            })),
        ];
    }
    async getReferenceGraph(entityTypeId, bundle) {
        const targetType = bundle ? `${entityTypeId}--${bundle}` : undefined;
        const resourceTypes = await this.client.listJsonApiResourceTypes();
        const firstType = targetType && resourceTypes.includes(targetType) ? targetType : resourceTypes.find((t) => t.startsWith(`${entityTypeId}--`));
        if (!firstType)
            return [];
        const sample = await this.client.getJsonApiCollection(firstType, { 'page[limit]': '1' });
        const first = Array.isArray(sample.data) ? sample.data[0] : sample.data;
        if (!first?.relationships)
            return [];
        return Object.entries(first.relationships).map(([fieldName, rel]) => {
            const firstRel = Array.isArray(rel.data) ? rel.data[0] : rel.data;
            return {
                from_bundle: firstType.split('--')[1],
                field_name: fieldName,
                target_entity_type: firstRel?.type?.split('--')[0] ?? 'unknown',
                target_bundle: firstRel?.type?.split('--')[1] ?? 'unknown',
            };
        });
    }
}
