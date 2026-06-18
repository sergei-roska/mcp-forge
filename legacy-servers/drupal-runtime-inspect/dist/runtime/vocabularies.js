export class VocabularyAdapter {
    client;
    constructor(client) {
        this.client = client;
    }
    async listVocabularies() {
        const resourceTypes = await this.client.listJsonApiResourceTypes();
        return resourceTypes
            .filter((type) => type.startsWith('taxonomy_term--'))
            .map((type) => {
            const [, vocabulary] = type.split('--');
            return {
                vocabulary: vocabulary ?? type,
                label: vocabulary ?? type,
                description: `Discovered from JSON:API resource type "${type}".`,
                term_count: 0,
            };
        })
            .sort((a, b) => a.vocabulary.localeCompare(b.vocabulary));
    }
}
//# sourceMappingURL=vocabularies.js.map