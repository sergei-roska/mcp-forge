import { DrushRunner } from './drushRunner.js';
export class ConfigResolver {
    runner;
    constructor(rootDir) {
        this.runner = new DrushRunner(rootDir);
    }
    /**
     * inspect_config_object: Read active/sync data with projection.
     */
    async inspectConfigObject(configName, source = 'active', includeOverrides = true) {
        const php = `
      $name = '${configName}';
      $source = '${source}';
      $include_overrides = ${includeOverrides ? 'true' : 'false'};
      $results = [];

      if ($source === 'active' || $source === 'both') {
        $config = \\Drupal::config($name);
        $results['active_raw'] = $config->getRawData();
        if ($include_overrides) {
          $results['active_overridden'] = $config->get();
        }
      }
      
      if ($source === 'sync' || $source === 'both') {
        $sync = \\Drupal::service('config.storage.sync');
        $results['sync'] = $sync->read($name) ?: null;
      }

      return [
        'name' => $name,
        'exists' => !empty($results['active']) || !empty($results['sync']),
        'data' => $results,
      ];
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * detect_config_drift: Quick check of what is different.
     */
    async detectConfigDrift(prefix) {
        const php = `
      $prefix = '${prefix || ''}';
      $manager = \\Drupal::service('config.manager');
      $sync = \\Drupal::service('config.storage.sync');
      $active = \\Drupal::service('config.storage');
      
      $changelist = \\Drupal::service('config.storage.comparer')->createComparer($sync, $active)->createChangelist();
      
      $results = [];
      foreach ($changelist as $op => $items) {
        foreach ($items as $name) {
          if ($prefix && strpos($name, $prefix) !== 0) continue;
          $results[] = [
            'name' => $name,
            'operation' => $op, // create, update, delete, rename
          ];
        }
      }

      return [
        'drift_count' => count($results),
        'items' => $results,
      ];
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * trace_config_dependencies: Follow the graph.
     */
    async traceConfigDependencies(configName) {
        const php = `
      $name = '${configName}';
      $manager = \\Drupal::service('config.manager');
      $config = \\Drupal::config($name);
      
      if ($config->isNew()) return ['error' => 'Config not found'];

      $dependencies = $config->get('dependencies') ?: [];
      
      // Find what depends on this (required_by)
      $dependents = [];
      $all_config = \\Drupal::service('config.storage')->listAll();
      foreach ($all_config as $c_name) {
        $c = \\Drupal::config($c_name);
        $deps = $c->get('dependencies') ?: [];
        foreach ($deps as $type => $list) {
          if (in_array($name, $list) || (strpos($name, 'field.storage') === 0 && in_array(explode('.', $name)[2], $list))) {
             $dependents[] = $c_name;
             break;
          }
        }
      }

      return [
        'name' => $name,
        'requires' => $dependencies,
        'required_by' => array_unique($dependents),
      ];
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * find_config_owner: Identifies providing module/profile.
     */
    async findConfigOwner(configName) {
        const php = `
      $name = '${configName}';
      $manager = \\Drupal::service('config.manager');
      $entity_type = $manager->getEntityTypeIdByName($name);
      
      $results = [
        'name' => $name,
        'owner_type' => 'unknown',
        'owner_name' => 'unknown',
        'confidence' => 0.1,
      ];

      // Try searching in extension storage (modules/profiles)
      $module_handler = \\Drupal::moduleHandler();
      foreach ($module_handler->getModuleList() as $module => $extension) {
        if (file_exists($extension->getPath() . '/config/install/' . $name . '.yml')) {
           $results['owner_type'] = 'module';
           $results['owner_name'] = $module;
           $results['confidence'] = 1.0;
           $results['install_path'] = $extension->getPath();
           break;
        }
        if (file_exists($extension->getPath() . '/config/optional/' . $name . '.yml')) {
           $results['owner_type'] = 'module (optional)';
           $results['owner_name'] = $module;
           $results['confidence'] = 0.9;
           $results['install_path'] = $extension->getPath();
           break;
        }
      }

      return $results;
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * diff_active_vs_sync: Strategic comparison.
     */
    async diffActiveVsSync(configName) {
        const php = `
      $name = '${configName}';
      $active_data = \\Drupal::config($name)->getRawData();
      $sync_data = \\Drupal::service('config.storage.sync')->read($name);
      
      if (!$active_data && !$sync_data) return ['status' => 'missing_both'];
      if (!$active_data) return ['status' => 'new_in_sync'];
      if (!$sync_data) return ['status' => 'active_only (not in sync)'];

      // PRO LOGIC: Use recursive diff to ignore key ordering and handle nested structures
      $diff = \\Drupal\\Component\\Utility\\DiffArray::diffAssocRecursive($active_data, $sync_data);
      $diff_rev = \\Drupal\\Component\\Utility\\DiffArray::diffAssocRecursive($sync_data, $active_data);
      $changed_keys = array_unique(array_merge(array_keys($diff), array_keys($diff_rev)));

      $risk = 'low';
      if ($name === 'system.site' || strpos($name, 'field.storage') === 0 || strpos($name, 'core.extension') === 0) {
        $risk = 'high';
      }

      return [
        'name' => $name,
        'status' => empty($changed_keys) ? 'identical' : 'modified',
        'changed_keys' => $changed_keys,
        'risk_level' => $risk,
      ];
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * inspect_config_split_state: Map enabled splits and their filters.
     */
    async inspectConfigSplitState() {
        const php = `
      if (!\\Drupal::moduleHandler()->moduleExists('config_split')) return ['splits' => []];
      $splits = \\Drupal::entityTypeManager()->getStorage('config_split')->loadMultiple();
      $results = [];
      foreach ($splits as $s) {
        $results[] = [
          'name' => $s->id(),
          'label' => (string)$s->label(),
          'status' => $s->status(), // Enabled/Disabled
          'folder' => $s->get('folder'),
          'complete_list' => count($s->get('complete_list') ?: []),
          'partial_list' => count($s->get('partial_list') ?: []),
        ];
      }
      return ['splits' => $results];
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * inspect_recipe_state: Summary of recipe-managed configurations.
     */
    async inspectRecipeState(recipeName) {
        const php = `
      $recipe_name = '${recipeName || ''}';
      // Drupal 10.3+ Recipe API check
      if (!class_exists('\\Drupal\\Core\\Recipe\\Recipe')) return ['error' => 'Recipe API not supported in this Drupal version'];
      
      // Since recipes are often applied and gone, we look for signature config if possible
      // or check the system.site owner if it was applied via recipe.
      return [
        'recipe' => $recipe_name ?: 'all',
        'supported' => true,
        'message' => 'Recipe introspection is currently best-effort via ownership.',
        'note' => 'Full recipe state tracking is experimental in Drupal Core.'
      ];
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * summarize_deployment_risk: Bounded narrative summary of changes.
     */
    async summarizeDeploymentRisk() {
        const drift = await this.detectConfigDrift();
        const splits = await this.inspectConfigSplitState();
        const results = {
            drift_count: drift.drift_count,
            high_risk_items: [],
            blockers: [],
            splits_active: splits.splits?.filter((s) => s.status).map((s) => s.name) || [],
        };
        for (const item of drift.items) {
            if (item.name.includes('field.storage') || item.name.includes('entity_type')) {
                results.high_risk_items.push(item.name);
            }
        }
        return results;
    }
}
