export class OperationsAdapter {
    client;
    constructor(client) {
        this.client = client;
    }
    async getWatchdog(filters = {}) {
        void this.client;
        return [
            {
                mode: 'api-only-limited',
                message: 'Watchdog access is not available via standard public Drupal APIs.',
                filters,
            },
        ];
    }
    async getQueueState() {
        return { mode: 'api-only-limited', message: 'Queue state is not available via standard public Drupal APIs.' };
    }
    async getCronState() {
        return { mode: 'api-only-limited', message: 'Cron state is not available via standard public Drupal APIs.' };
    }
    async getRuntimeHealth() {
        return {
            mode: 'api-only-limited',
            status: 'unknown',
            message: 'Runtime health aggregation is not available via standard public Drupal APIs.',
        };
    }
    async getEnvironmentSummary() {
        return {
            mode: 'api-only-limited',
            message: 'Environment diagnostics are not available via standard public Drupal APIs.',
        };
    }
}
