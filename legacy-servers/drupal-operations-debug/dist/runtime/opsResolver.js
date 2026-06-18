import { DrushRunner } from './drushRunner.js';
export class OpsResolver {
    runner;
    constructor(rootDir) {
        this.runner = new DrushRunner(rootDir);
    }
    /**
     * debug_watchdog: Retrieve bounded slices of log entries.
     */
    async getWatchdogLogs(options = {}) {
        const limit = options.limit || 20;
        const severity = options.severity ? `--severity=${options.severity}` : '';
        const type = options.type ? `--type=${options.type}` : '';
        const idArg = options.id ? `${options.id}` : '';
        // Drush watchdog:show usually output table, we'll try json if supported or parse manually
        // Most modern Drush supports --format=json
        const cmd = `watchdog:show ${idArg} ${severity} ${type} --limit=${limit} --format=json`;
        try {
            const output = await this.runner.exec(cmd);
            return JSON.parse(output);
        }
        catch (e) {
            // Fallback for older drush or if parsing fails
            return [{ error: 'Could not parse watchdog JSON. Output was too large or format unsupported.' }];
        }
    }
    /**
     * debug_queue_state: Summarize queue backlogs.
     */
    async getQueueState() {
        const php = `
      $queues = [
        'media_resizable_images',
        'update_fetch_task',
        'default',
      ];
      // We'll also try to find all queues in the DB
      $query = \\Drupal::database()->select('queue', 'q')
        ->fields('q', ['name'])
        ->groupBy('name');
      $query->addExpression('COUNT(item_id)', 'count');
      $results = $query->execute()->fetchAll();
      
      $data = [];
      foreach ($results as $row) {
        $data[] = [
          'queue_name' => $row->name,
          'item_count' => (int) $row->count,
        ];
      }
      return $data;
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * debug_cron_state: Cron history and status.
     */
    async getCronState() {
        const php = `
      return [
        'last_run' => \\Drupal::state()->get('system.cron_last'),
        'next_run_hint' => 'Calculated based on site config',
        'cron_key_configured' => !!\\Drupal::state()->get('system.cron_key'),
      ];
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * debug_cache_state: Cache bin stats.
     */
    async getCacheState(bin) {
        const php = `
      $bins = ${bin ? "['$bin']" : "['default', 'render', 'config', 'discovery', 'data']"};
      $stats = [];
      foreach ($bins as $b) {
        $table = 'cache_' . $b;
        if (\\Drupal::database()->schema()->tableExists($table)) {
          $count = \\Drupal::database()->select($table)->countQuery()->execute()->fetchField();
          $stats[] = [
            'bin' => $b,
            'entry_count' => (int)$count,
          ];
        }
      }
      return $stats;
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * debug_update_state: Schema and entity updates.
     */
    async getUpdateState() {
        try {
            const status = await this.runner.exec('updatedb:status --format=json');
            const data = JSON.parse(status);
            return {
                pending_schema_updates: data,
                drupal_version: 'See environment'
            };
        }
        catch (e) {
            return { error: 'Failed to retrieve update status.' };
        }
    }
    /**
     * debug_environment_summary: Safe system diagnostics.
     */
    async getEnvironmentSummary() {
        const php = `
      $container = \\Drupal::getContainer();
      return [
        'drupal_version' => \\Drupal::VERSION,
        'php_version' => PHP_VERSION,
        'db_driver' => \\Drupal::database()->driver(),
        'maintenance_mode' => \\Drupal::state()->get('system.maintenance_mode') ? 'ON' : 'OFF',
        'site_path' => \\Drupal::service('kernel')->getSitePath(),
        'cache_backened_default' => get_class(\\Drupal::cache()),
      ];
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * debug_state_system: Inspect selected state keys (Filtered Aliases).
     */
    async getStateValue(key) {
        const allowlist = [
            'system.cron_last',
            'system.maintenance_mode',
            'node.type_settings',
            'install_profile',
            'install_time'
        ];
        if (!allowlist.includes(key) && !key.startsWith('system.')) {
            return { error: 'State key restricted for security.' };
        }
        const php = "return \\Drupal::state()->get('" + key + "');";
        const val = await this.runner.evaluate(php);
        return { key, value: val };
    }
    /**
     * debug_system_log: Tail a file on the server.
     */
    async getSystemLog(path, lines = 50) {
        try {
            // Use tail for efficiency
            const cmd = `tail -n ${lines} ${path}`;
            const output = await this.runner.execRaw(cmd);
            return {
                path,
                content: output,
                line_count: lines
            };
        }
        catch (e) {
            return { error: `Failed to read log at ${path}: ${e.message}` };
        }
    }
}
