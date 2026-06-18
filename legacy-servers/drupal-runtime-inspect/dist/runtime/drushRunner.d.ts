/**
 * DrushRunner — The Bridge to Drupal.
 * Executes PHP code within the active Drupal environment.
 */
export declare class DrushRunner {
    private rootDir;
    private environment;
    private drupalDocroot;
    constructor(rootDir: string);
    private detectEnvironment;
    /**
     * Evaluate dynamic PHP and return parsed JSON result.
     */
    evaluate(phpCode: string): Promise<any>;
    /**
     * Generic Command Execution Wrapper.
     */
    exec(command: string): Promise<string>;
    /**
     * Raw Shell Execution (no Drush prefix).
     * Executes commands inside the container if using Lando/DDEV.
     */
    execRaw(command: string): Promise<string>;
}
//# sourceMappingURL=drushRunner.d.ts.map