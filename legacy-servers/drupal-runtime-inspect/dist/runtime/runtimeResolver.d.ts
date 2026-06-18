export interface RuntimeFilterArgs {
    query?: string;
    fields?: string[];
    limit?: number;
    offset?: number;
}
export declare class RuntimeResolver {
    private runner;
    constructor(rootDir: string);
    inspectEntityTypes(args?: RuntimeFilterArgs): Promise<any>;
    inspectBundles(entityTypeId: string): Promise<any>;
    inspectFields(entityTypeId: string, bundle?: string): Promise<any>;
    inspectRoutes(args?: RuntimeFilterArgs): Promise<any>;
    inspectModules(args?: RuntimeFilterArgs): Promise<any>;
    inspectThemes(): Promise<any>;
    inspectServices(args?: RuntimeFilterArgs): Promise<any>;
    inspectPermissions(query?: string): Promise<any>;
    inspectMenus(): Promise<any>;
    inspectVocabularies(): Promise<any>;
    inspectPlugins(query?: string): Promise<any>;
    searchRuntimeObjects(query: string): Promise<any>;
}
//# sourceMappingURL=runtimeResolver.d.ts.map