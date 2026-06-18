import { DrushRunner } from './drushRunner.js';
import { existsSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { loadConfigFile, listConfigNames } from '@agent-forge/filesystem-index';
const execFileAsync = promisify(execFile);
export class ConfigResolver {
    runner;
    rootDir;
    syncDir = null;
    constructor(rootDir) {
        this.rootDir = rootDir;
        this.runner = new DrushRunner(rootDir);
        this.syncDir = this.findSyncDir();
    }
    findSyncDir() {
        const candidates = [
            join(this.rootDir, 'config/sync'),
            join(this.rootDir, 'web/sites/default/files/config/sync'), // simplistic
            join(this.rootDir, 'web/sites/default/config/sync'),
        ];
        for (const c of candidates) {
            if (existsSync(c))
                return c;
        }
        // Deep search if not found in common spots?
        return null;
    }
    async loadSyncFile(name) {
        if (!this.syncDir)
            return null;
        try {
            const result = await loadConfigFile(this.syncDir, name);
            return result?.data || null;
        }
        catch {
            return null;
        }
    }
    /**
     * inspect_config_object: Read active/sync data with projection.
     */
    async inspectConfigObject(configName, source = 'active', includeOverrides = true) {
        const safeName = configName.replace(/'/g, "\\'");
        try {
            const php = `
        $name = '${safeName}';
        $source = '${source}';
        $include_overrides = ${includeOverrides ? 'true' : 'false'};
        $results = [];

        if ($source === 'active' || $source === 'both') {
          $config = \\Drupal::config($name);
          if ($config) {
            $results['active_raw'] = $config->getRawData();
            if ($include_overrides) {
              $results['active_overridden'] = $config->get();
            }
          }
        }
        
        if ($source === 'sync' || $source === 'both') {
          $sync = \\Drupal::service('config.storage.sync');
          $results['sync'] = $sync->read($name) ?: null;
        }

        return [
          'name' => $name,
          'exists' => !empty($results),
          'data' => $results,
          'method' => 'drush',
        ];
      `;
            return await this.runner.evaluate(php);
        }
        catch (error) {
            if (error.message.includes('Bootstrap Error') || source === 'sync' || source === 'both') {
                const syncData = await this.loadSyncFile(configName);
                return {
                    name: configName,
                    exists: !!syncData,
                    data: {
                        sync: syncData,
                        active_raw: null,
                        active_overridden: null,
                        warning: 'Active storage unavailable (Drush bootstrap failed).'
                    },
                    method: 'filesystem_fallback',
                    error: error.message
                };
            }
            throw error;
        }
    }
    /**
     * detect_config_drift: Quick check of what is different.
     */
    async detectConfigDrift(args = {}) {
        const limit = args.limit || 50;
        const offset = args.offset || 0;
        const prefix = (args.prefix || '').replace(/'/g, "\\'");
        try {
            const php = `
        $prefix = '${prefix}';
        $manager = \\Drupal::service('config.manager');
        $sync = \\Drupal::service('config.storage.sync');
        $active = \\Drupal::service('config.storage');
        
        $comparer = \\Drupal::service('config.storage.comparer')->createComparer($sync, $active);
        $changelist = $comparer->createChangelist();
        
        $results = [];
        foreach ($changelist as $op => $items) {
          foreach ($items as $name) {
            if ($prefix && strpos($name, $prefix) !== 0) continue;
            $results[] = [
              'name' => $name,
              'operation' => $op,
            ];
          }
        }

        $total = count($results);
        $items = array_slice($results, ${offset}, ${limit});
        return ['items' => $items, 'drift_count' => $total, 'has_more' => ($total > ${offset} + ${limit}), 'method' => 'drush'];
      `;
            return await this.runner.evaluate(php);
        }
        catch (error) {
            // Drift detection is impossible without Active.
            // We return null for drift_count to signal that we don't know the drift state.
            const allSync = this.syncDir ? readdirSync(this.syncDir).filter(f => f.endsWith('.yml')).map(f => f.replace('.yml', '')) : [];
            const filtered = allSync.filter(name => !args.prefix || name.startsWith(args.prefix));
            return {
                items: [],
                drift_count: null,
                total_sync_items: filtered.length,
                method: 'filesystem_fallback',
                warning: `Drift detection unavailable: ${error.message}`,
                error: error.message
            };
        }
    }
    /**
     * trace_config_dependencies: Follow the graph.
     */
    async traceConfigDependencies(configName) {
        const safeName = configName.replace(/'/g, "\\'");
        try {
            const php = `
        $name = '${safeName}';
        $config = \\Drupal::config($name);
        if ($config->isNew()) return ['error' => 'Config not found: ' . $name];

        $dependencies = $config->get('dependencies') ?: [];
        
        $dependents = [];
        $all_config = \\Drupal::service('config.storage')->listAll();
        foreach ($all_config as $c_name) {
          $c_data = \\Drupal::service('config.storage')->read($c_name);
          $deps = $c_data['dependencies'] ?? [];
          foreach ($deps as $type => $list) {
            if (is_array($list) && (in_array($name, $list) || (strpos($name, 'field.storage') === 0 && in_array(explode('.', $name)[2], $list)))) {
               $dependents[] = $c_name;
               break;
            }
          }
        }

        return [
          'name' => $name,
          'requires' => $dependencies,
          'required_by' => array_unique($dependents),
          'method' => 'drush',
        ];
      `;
            return await this.runner.evaluate(php);
        }
        catch (error) {
            // Local fallback for dependencies
            const config = await this.loadSyncFile(configName);
            if (!config)
                return { error: `Config ${configName} not found in sync storage, and Drush failed.` };
            const requires = config.dependencies || {};
            // Attempt to find dependents by scanning sync dir
            const dependents = [];
            if (this.syncDir) {
                const fileNames = await listConfigNames(this.syncDir);
                for (const name of fileNames) {
                    if (name === configName)
                        continue;
                    try {
                        const content = await this.loadSyncFile(name);
                        const deps = content?.dependencies || {};
                        for (const type of Object.keys(deps)) {
                            if (Array.isArray(deps[type]) && deps[type].includes(configName)) {
                                dependents.push(name);
                                break;
                            }
                        }
                    }
                    catch { }
                }
            }
            return {
                name: configName,
                requires,
                required_by: dependents,
                method: 'filesystem_fallback',
                warning: 'Drush bootstrap failed. Results based on sync storage files.'
            };
        }
    }
    /**
     * find_config_owner: Identifies providing module/profile.
     */
    async findConfigOwner(configName) {
        try {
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
        catch (error) {
            return {
                name: configName,
                owner_type: 'unknown',
                owner_name: 'unknown',
                confidence: 0,
                warning: 'Owner detection failed: Drush bootstrap failed. Deep codebase scanning not implemented in fallback mode.',
                method: 'error_fallback'
            };
        }
    }
    /**
     * diff_active_vs_sync: Strategic comparison.
     */
    async diffActiveVsSync(configName) {
        const safeName = configName.replace(/'/g, "\\'");
        try {
            const php = `
        $name = '${safeName}';
        $config = \\Drupal::config($name);
        $active_data = $config->getRawData();
        $sync_data = \\Drupal::service('config.storage.sync')->read($name);
        
        if (!$active_data && !$sync_data) return ['status' => 'missing_both'];
        if (!$active_data) return ['status' => 'new_in_sync'];
        if (!$sync_data) return ['status' => 'active_only (not in sync)'];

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
          'method' => 'drush',
        ];
      `;
            return await this.runner.evaluate(php);
        }
        catch (error) {
            const syncData = await this.loadSyncFile(configName);
            return {
                name: configName,
                status: syncData ? 'sync_only (active_unavailable)' : 'missing_both',
                warning: 'Diff unavailable: Drush bootstrap failed.',
                sync_keys: syncData ? Object.keys(syncData) : [],
                method: 'filesystem_fallback'
            };
        }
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
        try {
            const drift = await this.detectConfigDrift({});
            const splits = await this.inspectConfigSplitState();
            const results = {
                drift_count: drift.drift_count, // might be null
                high_risk_items: [],
                blockers: [],
                splits_active: splits.splits?.filter((s) => s.status).map((s) => s.name) || [],
                warning: drift.warning || undefined,
                method: drift.method
            };
            if (drift.items) {
                for (const item of drift.items) {
                    if (item.name.includes('field.storage') || item.name.includes('entity_type')) {
                        results.high_risk_items.push(item.name);
                    }
                }
            }
            if (drift.drift_count === null) {
                results.blockers.push('Drift detection failed. Cannot accurately assess deployment risk.');
            }
            return results;
        }
        catch (error) {
            return {
                drift_count: null,
                high_risk_items: [],
                blockers: ['Deployment risk summary unavailable: Drupal bootstrap failed.'],
                method: 'error_fallback'
            };
        }
    }
}
