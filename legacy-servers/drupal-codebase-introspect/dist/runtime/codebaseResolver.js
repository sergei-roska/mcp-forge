import { DrushRunner } from './drushRunner.js';
/**
 * CodebaseResolver — Bridges Runtime definitions to File Locations.
 * (Spec 04)
 */
export class CodebaseResolver {
    runner;
    constructor(rootDir) {
        this.runner = new DrushRunner(rootDir);
    }
    /**
     * list_custom_modules: Find and metadata custom extensions.
     */
    async listCustomModules(query) {
        const php = `
      $modules = \\Drupal::moduleHandler()->getModuleList();
      $custom = [];
      foreach ($modules as $name => $extension) {
        $path = $extension->getPath();
        // Heuristic for custom modules: path includes 'custom/'
        if (strpos($path, 'custom/') !== false || strpos($path, 'features/') !== false) {
           $info = \\Drupal::service('extension.list.module')->getExtensionInfo($name);
           $custom[] = [
             'machine_name' => $name,
             'path' => $path,
             'name' => $info['name'] ?? $name,
             'package' => $info['package'] ?? 'Custom',
             'description' => $info['description'] ?? '',
           ];
        }
      }
      return $custom;
    `;
        let list = await this.runner.evaluate(php);
        if (query) {
            const q = query.toLowerCase();
            list = list.filter((m) => m.machine_name.toLowerCase().includes(q) ||
                m.name.toLowerCase().includes(q));
        }
        return list;
    }
    /**
     * find_hook_implementations: Resolve hook to file/line using Reflection.
     */
    async findHookImplementations(hookName) {
        const php = `
      $hook = '${hookName}';
      $implementations = [];
      $module_handler = \\Drupal::moduleHandler();
      
      // Get all modules implementing the hook
      $modules = $module_handler->getImplementations($hook);
      
      foreach ($modules as $module) {
        $function = $module . '_' . $hook;
        if (function_exists($function)) {
          $refl = new \\ReflectionFunction($function);
          $implementations[] = [
            'symbol' => $function,
            'file_path' => $refl->getFileName(),
            'line' => $refl->getStartLine(),
            'module' => $module,
            'confidence' => 1.0,
          ];
        }
      }
      return $implementations;
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * find_service_definitions: Map container services to classes.
     */
    async findServiceDefinitions(serviceId, className) {
        const php = `
      $container = \\Drupal::getContainer();
      $services = [];
      $definitions = $container->getDefinitions();
      
      foreach ($definitions as $id => $def) {
        $class = $def->getClass();
        // Filter by id or class if provided
        if ('${serviceId || ''}' && $id !== '${serviceId}') continue;
        if ('${className || ''}' && strpos($class, '${className}') === false) continue;
        
        $file = '';
        if (class_exists($class)) {
          $refl = new \\ReflectionClass($class);
          $file = $refl->getFileName();
        }

        $services[] = [
          'service_id' => $id,
          'class' => $class,
          'file_path' => $file,
          'tags' => array_keys($def->getTags()),
        ];
      }
      return array_slice($services, 0, 50); // Limit for safety
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * find_controller_handlers: Route mapping to controllers.
     */
    async findControllerHandlers(routeName, path) {
        const php = `
      $router = \\Drupal::service('router.no_access_checks');
      $collection = $router->getRouteCollection();
      $handlers = [];

      foreach ($collection as $name => $route) {
        if ('${routeName || ''}' && $name !== '${routeName}') continue;
        $curr_path = $route->getPath();
        if ('${path || ''}' && strpos($curr_path, '${path}') === false) continue;

        $controller = $route->getDefault('_controller') ?? $route->getDefault('_form');
        if (!$controller) continue;

        $file = '';
        if (is_string($controller) && strpos($controller, '::') !== false) {
          list($class, $method) = explode('::', $controller);
          if (class_exists($class)) {
             $refl = new \\ReflectionClass($class);
             $file = $refl->getFileName();
          }
        }

        $handlers[] = [
          'route_name' => $name,
          'path' => $curr_path,
          'controller' => $controller,
          'file_path' => $file,
        ];
        
        if (count($handlers) > 20) break;
      }
      return $handlers;
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * find_preprocess_functions: Find theme preprocess hooks.
     */
    async findPreprocessFunctions(hook, themeName) {
        const php = `
      $hook = '${hook || ''}';
      $theme = '${themeName || ''}';
      $all_funcs = get_defined_functions();
      $user_funcs = $all_funcs['user'];
      $matches = [];

      foreach ($user_funcs as $func) {
        if (strpos($func, 'preprocess') === false) continue;
        if ($hook && strpos($func, $hook) === false) continue;
        if ($theme && strpos($func, $theme) !== 0 && strpos($func, 'template') !== 0) continue;

        $refl = new \\ReflectionFunction($func);
        $matches[] = [
          'function_name' => $func,
          'file_path' => $refl->getFileName(),
          'line' => $refl->getStartLine(),
        ];
      }
      return array_slice($matches, 0, 30);
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * find_event_subscribers: Locate Symfony event subscribers in the container.
     */
    async findEventSubscribers(eventName) {
        const php = `
      $container = \\Drupal::getContainer();
      $subscribers = [];
      $dispatcher = $container->get('event_dispatcher');
      // For D9/D10 we'll check the 'event_dispatcher' directly or service tags
      $definitions = $container->getDefinitions();
      foreach ($definitions as $id => $def) {
        if ($def->hasTag('event_subscriber')) {
          $class = $def->getClass();
          if (class_exists($class)) {
            $refl = new \\ReflectionClass($class);
            $events = [];
            if ($refl->hasMethod('getSubscribedEvents')) {
               $events = $class::getSubscribedEvents();
               if ('${eventName || ''}' && !isset($events['${eventName}'])) continue;
            }
            $subscribers[] = [
              'service_id' => $id,
              'class' => $class,
              'events' => array_keys($events),
              'file_path' => $refl->getFileName(),
            ];
          }
        }
      }
      return $subscribers;
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * find_plugin_classes: Resolve plugins via Manager discovery.
     */
    async findPluginClasses(pluginType, pluginId) {
        const php = `
      // This is a complex one as Drupal has many managers.
      // We'll prioritize common ones like Blocks, Elements, Fields.
      $managers = [
        'plugin.manager.block' => 'Block',
        'plugin.manager.field.widget' => 'FieldWidget',
        'plugin.manager.field.formatter' => 'FieldFormatter',
        'plugin.manager.element.info' => 'Element',
      ];
      
      $results = [];
      foreach ($managers as $service => $type) {
         if ('${pluginType || ''}' && strpos($type, '${pluginType}') === false) continue;
         if (\\Drupal::hasService($service)) {
            $manager = \\Drupal::service($service);
            $definitions = $manager->getDefinitions();
            foreach ($definitions as $id => $def) {
               if ('${pluginId || ''}' && $id !== '${pluginId}') continue;
               $class = $def['class'] ?? '';
               $file = '';
               if ($class && class_exists($class)) {
                 $refl = new \\ReflectionClass($class);
                 $file = $refl->getFileName();
               }
               $results[] = [
                 'plugin_type' => $type,
                 'plugin_id' => $id,
                 'class' => $class,
                 'file_path' => $file,
               ];
            }
         }
      }
      return $results;
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * find_form_classes: Resolve Forms to classes.
     */
    async findFormClasses(className) {
        const php = `
      // Forms are harder as they aren't always in a registry.
      // We'll scan for common Form bases or uses Reflection on a known class.
      if ('${className || ''}' && class_exists('${className}')) {
         $refl = new \\ReflectionClass('${className}');
         return [[
           'class' => '${className}',
           'file_path' => $refl->getFileName(),
           'is_form_base' => $refl->isSubclassOf('\\Drupal\\Core\\Form\\FormBase'),
         ]];
      }
      return [];
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * find_drush_commands: Locate Drush command definitions.
     */
    async findDrushCommands(commandName) {
        const php = `
      $container = \\Drupal::getContainer();
      $commands = [];
      $definitions = $container->getDefinitions();
      foreach ($definitions as $id => $def) {
        if ($def->hasTag('drush.command')) {
          $class = $def->getClass();
          if (class_exists($class)) {
            $refl = new \\ReflectionClass($class);
            $commands[] = [
              'service_id' => $id,
              'class' => $class,
              'file_path' => $refl->getFileName(),
            ];
          }
        }
      }
      return $commands;
    `;
        return await this.runner.evaluate(php);
    }
    /**
     * summarize_code_inventory: Narrative metadata overview.
     */
    async summarizeCodeInventory() {
        const php = `
      $modules = \\Drupal::moduleHandler()->getModuleList();
      $custom_count = 0;
      $custom_paths = [];
      foreach ($modules as $name => $ext) {
         if (strpos($ext->getPath(), 'custom/') !== false) {
           $custom_count++;
           $custom_paths[] = $name;
         }
      }
      
      $services = array_keys(\\Drupal::getContainer()->getServiceIds());
      $routes = count(\\Drupal::service('router.no_access_checks')->getRouteCollection());

      return [
        'custom_modules' => $custom_count,
        'custom_list' => $custom_paths,
        'total_services' => count($services),
        'total_routes' => $routes,
        'drupal_version' => \\Drupal::VERSION,
      ];
    `;
        return await this.runner.evaluate(php);
    }
}
