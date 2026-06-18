import { execSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { resolve } from 'node:path';
/**
 * DrushRunner — The Bridge to Drupal.
 * Executes PHP code within the active Drupal environment.
 */
export class DrushRunner {
    rootDir;
    drushPath;
    constructor(rootDir) {
        this.rootDir = rootDir;
        // Common drush locations
        const vendorDrush = resolve(rootDir, 'vendor/bin/drush');
        this.drushPath = existsSync(vendorDrush) ? vendorDrush : 'drush';
    }
    /**
     * Evaluate dynamic PHP and return parsed JSON result.
     */
    async evaluate(phpCode) {
        const wrappedCode = `echo json_encode((${phpCode}), JSON_UNESCAPED_SLASHES);`;
        const command = `${this.drushPath} php-eval '${wrappedCode.replace(/'/g, "'\\''")}'`;
        try {
            const output = execSync(command, {
                cwd: this.rootDir,
                maxBuffer: 10 * 1024 * 1024, // 10MB
                encoding: 'utf-8',
            });
            return JSON.parse(output.trim());
        }
        catch (error) {
            const stderr = error.stderr?.toString() || '';
            throw new Error(`Drush execution failed: ${error.message}\nStderr: ${stderr}`);
        }
    }
    /**
     * Generic Command Execution Wrapper.
     */
    async exec(command) {
        try {
            return execSync(`${this.drushPath} ${command}`, {
                cwd: this.rootDir,
                maxBuffer: 10 * 1024 * 1024,
                encoding: 'utf-8',
            });
        }
        catch (error) {
            throw new Error(`Drush command failed: ${error.message}`);
        }
    }
}
