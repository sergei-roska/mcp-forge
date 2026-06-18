export class YamlRoutes {
    yaml;
    constructor(yaml) {
        this.yaml = yaml;
    }
    async listRoutes() {
        const files = await this.yaml.scan('.routing.yml');
        const routes = [];
        for (const f of files) {
            if (f.data && typeof f.data === 'object') {
                for (const [id, def] of Object.entries(f.data)) {
                    if (typeof def !== 'object' || !def)
                        continue;
                    let controller = '';
                    if (def.defaults) {
                        controller = def.defaults._controller || def.defaults._form || '';
                    }
                    routes.push({
                        route_name: id,
                        path: def.path || '',
                        controller,
                        file: f.file,
                    });
                }
            }
        }
        return routes;
    }
}
