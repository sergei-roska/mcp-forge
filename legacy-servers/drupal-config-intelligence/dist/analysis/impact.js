export class ConfigImpact {
    diff;
    deps;
    constructor(diff, deps) {
        this.diff = diff;
        this.deps = deps;
    }
    async analyze(name) {
        const diffRes = await this.diff.compare(name);
        const depsRes = await this.deps.trace(name, 1, 'required_by');
        const touchedDomains = [];
        if (name.startsWith('field.'))
            touchedDomains.push('data_schema');
        if (name.startsWith('views.view.'))
            touchedDomains.push('ui_display');
        if (name.startsWith('core.extension'))
            touchedDomains.push('module_lifecycle');
        const followups = [];
        if (diffRes.risk_level === 'high')
            followups.push('Manual database backup verification recommended');
        if (depsRes.required_by.length > 0)
            followups.push(`Verify dependent objects: ${depsRes.required_by.slice(0, 3).join(', ')}...`);
        return {
            target: name,
            impact_summary: `Deployment of ${name} is ${diffRes.status}. It has ${depsRes.required_by.length} dependents.`,
            touched_domains: touchedDomains,
            risk_level: diffRes.risk_level,
            required_followups: followups
        };
    }
}
