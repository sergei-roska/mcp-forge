import { loadConfigFile, listConfigNames } from '@agent-forge/filesystem-index';
export class ConfigAnalysisAdapter {
    client;
    configDir;
    constructor(client, configDir) {
        this.client = client;
        this.configDir = configDir;
    }
    async inspectConfig(configName, source) {
        const results = {
            config_name: configName,
            warnings: [],
        };
        if (source === 'active' || source === 'both') {
            // API-only mode: Drupal core does not expose active config objects via a stable public endpoint.
            results.active = null;
            results.warnings.push('Active config introspection is unavailable via standard public Drupal APIs.');
        }
        if (source === 'sync' || source === 'both') {
            results.sync = await loadConfigFile(this.configDir, configName);
        }
        return results;
    }
    async detectDrift(prefix) {
        void this.client;
        const names = await listConfigNames(this.configDir, prefix);
        return {
            mode: 'api-only-limited',
            message: 'Drift detection between active and sync requires privileged introspection not exposed by standard public Drupal APIs.',
            sync_config_count: names.length,
            prefix: prefix ?? '',
        };
    }
    async getDependencies(configName) {
        const sync = await loadConfigFile(this.configDir, configName);
        const data = sync?.data;
        const dependencies = (data?.dependencies ?? {});
        return {
            config_name: configName,
            dependencies,
            source: 'config_sync',
        };
    }
}
