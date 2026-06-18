export class DeploymentRisk {
    drift;
    splits;
    constructor(drift, splits) {
        this.drift = drift;
        this.splits = splits;
    }
    async summarize() {
        const driftRes = await this.drift.detect();
        const splitRes = await this.splits.list();
        const riskItems = [];
        const blockers = [];
        const checks = ['Check if all config is exported to sync storage.'];
        if (driftRes.drift_count === null) {
            blockers.push('Drift detection failed due to Drush bootstrap failure.');
        }
        else {
            for (const item of driftRes.items) {
                if (item.name.includes('field.storage') || item.name.includes('core.extension')) {
                    riskItems.push(item.name);
                }
            }
        }
        const activeSplits = splitRes.filter(s => s.status).map(s => s.name);
        if (activeSplits.length > 0) {
            checks.push(`Verify split-specific config for: ${activeSplits.join(', ')}`);
        }
        let summary = `Found ${driftRes.drift_count ?? 'unknown'} items drifting.`;
        if (blockers.length > 0)
            summary = `INCOMPLETE: ${blockers[0]}`;
        return {
            summary,
            highest_risk_items: riskItems,
            blockers,
            suggested_checks: checks
        };
    }
}
