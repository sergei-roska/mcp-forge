import { DrupalClient, type DrupalVocabularyInfo } from '@agent-forge/drupal-api-client';
export declare class VocabularyAdapter {
    private client;
    constructor(client: DrupalClient);
    listVocabularies(): Promise<DrupalVocabularyInfo[]>;
}
//# sourceMappingURL=vocabularies.d.ts.map