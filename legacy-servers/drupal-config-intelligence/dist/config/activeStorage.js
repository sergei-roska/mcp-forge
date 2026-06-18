export class ActiveStorage {
    runner;
    constructor(runner) {
        this.runner = runner;
    }
    async read(name, includeOverrides = true) {
        const safeName = name.replace(/'/g, "\\'");
        const php = `
      $name = '${safeName}';
      $config = \\Drupal::config($name);
      if ($config->isNew()) return null;
      $results = [
        'name' => $name,
        'data' => $config->getRawData(),
      ];
      if (${includeOverrides ? 'true' : 'false'}) {
        $results['overrides'] = $config->get();
      }
      return $results;
    `;
        const result = await this.runner.evaluate(php);
        return result || null;
    }
    async list(prefix) {
        const safePrefix = (prefix || '').replace(/'/g, "\\'");
        const php = `
      $prefix = '${safePrefix}';
      return \\Drupal::service('config.storage')->listAll($prefix);
    `;
        return await this.runner.evaluate(php) || [];
    }
}
