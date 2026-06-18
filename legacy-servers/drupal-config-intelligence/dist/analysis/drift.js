export class ConfigDrift {
    runner;
    sync;
    constructor(runner, sync) {
        this.runner = runner;
        this.sync = sync;
    }
    async detect(prefix) {
        const safePrefix = (prefix || '').replace(/'/g, "\\'");
        try {
            const php = `
        $prefix = '${safePrefix}';
        $manager = \\Drupal::service('config.manager');
        $sync = \\Drupal::service('config.storage.sync');
        $active = \\Drupal::service('config.storage');
        
        $comparer = new \\Drupal\\Core\\Config\\StorageComparer($sync, $active);
        $comparer->createChangelist();
        $changelist = $comparer->getChangelist();
        
        $results = [];
        foreach ($changelist as $op => $items) {
          foreach ($items as $name) {
            if ($prefix && strpos($name, $prefix) !== 0) continue;
            $results[] = ['name' => $name, 'operation' => $op];
          }
        }
        return ['items' => $results, 'drift_count' => count($results), 'ignored_count' => 0];
      `;
            const result = await this.runner.evaluate(php);
            return result;
        }
        catch (error) {
            return {
                drift_count: null,
                items: [],
                ignored_count: 0,
                warning: `Drift detection failed: ${error.message}`
            };
        }
    }
}
