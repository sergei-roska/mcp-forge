export class YamlServices {
    yaml;
    constructor(yaml) {
        this.yaml = yaml;
    }
    async listServices() {
        const files = await this.yaml.scan('.services.yml');
        const services = [];
        for (const f of files) {
            if (f.data && f.data.services) {
                for (const [id, def] of Object.entries(f.data.services)) {
                    if (id === '_defaults' || typeof def !== 'object' || !def)
                        continue;
                    const tags = [];
                    if (def.tags) {
                        for (const tag of def.tags) {
                            if (tag.name)
                                tags.push(tag.name);
                        }
                    }
                    services.push({
                        service_id: id,
                        class: def.class || '',
                        tags,
                        file: f.file,
                    });
                }
            }
        }
        return services;
    }
}
