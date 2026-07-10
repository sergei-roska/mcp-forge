<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Mcp\Server;
use Mcp\Server\Transport\StdioTransport;
use DrupalMcp\Static\Adapter\FileAdapter;
use DrupalMcp\Static\Tools\ListCustomModules;
use DrupalMcp\Static\Tools\FindHookImplementations;
use DrupalMcp\Static\Tools\FindServiceDefinitions;
use DrupalMcp\Static\Tools\FindEventSubscribers;
use DrupalMcp\Static\Tools\FindPluginClasses;
use DrupalMcp\Static\Tools\FindFormClasses;
use DrupalMcp\Static\Tools\FindControllerHandlers;
use DrupalMcp\Static\Tools\FindPreprocessFunctions;
use DrupalMcp\Static\Tools\FindDrushCommands;
use DrupalMcp\Static\Tools\TraceRuntimeToCode;
use DrupalMcp\Static\Tools\SummarizeCodeInventory;
use DrupalMcp\Static\Tools\ReadSyncConfig;
use DrupalMcp\SharedArgs\SharedArgsSchema;

$projectRoot = getenv('PROJECT_ROOT');
$drupalRoot = getenv('DRUPAL_ROOT') ?: null;
if (!$projectRoot) {
    fwrite(STDERR, "ENV_NOT_READY: PROJECT_ROOT environment variable is required.\n");
    exit(1);
}

try {
    $adapter = new FileAdapter($projectRoot, $drupalRoot);
} catch (\Exception $e) {
    fwrite(STDERR, "ENV_NOT_READY: " . $e->getMessage() . "\n");
    exit(1);
}

$container = new \Mcp\Capability\Registry\Container();

$builder = Server::builder()
    ->setServerInfo('drupal-static', '0.1.0')
    ->setContainer($container);

// Register Tools
$listCustomModules = new ListCustomModules($adapter);
$container->set(ListCustomModules::class, $listCustomModules);
$builder->addTool(
    [ListCustomModules::class, 'execute'],
    'list_custom_modules',
    'List installed custom modules and their paths by scanning the directory structure.'
);

$findHookImplementations = new FindHookImplementations($adapter);
$container->set(FindHookImplementations::class, $findHookImplementations);
$builder->addTool(
    [FindHookImplementations::class, 'execute'],
    'find_hook_implementations',
    'Locate where a specific Drupal hook is implemented across all custom/contrib modules.'
);

$findServiceDefinitions = new FindServiceDefinitions($adapter);
$container->set(FindServiceDefinitions::class, $findServiceDefinitions);
$builder->addTool(
    [FindServiceDefinitions::class, 'execute'],
    'find_service_definitions',
    'Map service IDs and PHP classes defined in *.services.yml files.'
);

$findEventSubscribers = new FindEventSubscribers($adapter);
$container->set(FindEventSubscribers::class, $findEventSubscribers);
$builder->addTool(
    [FindEventSubscribers::class, 'execute'],
    'find_event_subscribers',
    'Identify Symfony event subscribers configured in service files or classes.'
);

$findPluginClasses = new FindPluginClasses($adapter);
$container->set(FindPluginClasses::class, $findPluginClasses);
$builder->addTool(
    [FindPluginClasses::class, 'execute'],
    'find_plugin_classes',
    'Search for classes annotated or registered as plugins of a specific type.'
);

$findFormClasses = new FindFormClasses($adapter);
$container->set(FindFormClasses::class, $findFormClasses);
$builder->addTool(
    [FindFormClasses::class, 'execute'],
    'find_form_classes',
    'Map form class names to their PHP file paths.'
);

$findControllerHandlers = new FindControllerHandlers($adapter);
$container->set(FindControllerHandlers::class, $findControllerHandlers);
$builder->addTool(
    [FindControllerHandlers::class, 'execute'],
    'find_controller_handlers',
    'Map route definitions inside *.routing.yml files to their controller classes and methods.'
);

$findPreprocessFunctions = new FindPreprocessFunctions($adapter);
$container->set(FindPreprocessFunctions::class, $findPreprocessFunctions);
$builder->addTool(
    [FindPreprocessFunctions::class, 'execute'],
    'find_preprocess_functions',
    'Identify theme preprocess functions in .theme and .module files.'
);

$findDrushCommands = new FindDrushCommands($adapter);
$container->set(FindDrushCommands::class, $findDrushCommands);
$builder->addTool(
    [FindDrushCommands::class, 'execute'],
    'find_drush_commands',
    'Scan codebase for classes defining custom Drush commands.'
);

$traceRuntimeToCode = new TraceRuntimeToCode($adapter);
$container->set(TraceRuntimeToCode::class, $traceRuntimeToCode);
$builder->addTool(
    [TraceRuntimeToCode::class, 'execute'],
    'trace_runtime_to_code',
    'Unified entry point to resolve a runtime symbol back to its static file location.'
);

$summarizeCodeInventory = new SummarizeCodeInventory($adapter);
$container->set(SummarizeCodeInventory::class, $summarizeCodeInventory);
$builder->addTool(
    [SummarizeCodeInventory::class, 'execute'],
    'summarize_code_inventory',
    'Generates a narrative overview summarizing custom modules, total routes, and services discovered.'
);

$readSyncConfig = new ReadSyncConfig($adapter);
$container->set(ReadSyncConfig::class, $readSyncConfig);
$builder->addTool(
    handler: [ReadSyncConfig::class, 'execute'],
    name: 'read_sync_config',
    description: 'Reads config/sync/*.yml files statically from disk. Represents the target state in Git vs the active DB state.',
    inputSchema: [
        'type' => 'object',
        'properties' => SharedArgsSchema::merge([
            'config_name' => ['type' => 'string', 'description' => 'Optional exact name or prefix (e.g., "system.site", "node.type.") of the configuration files to filter by.'],
            'pattern' => ['type' => 'string', 'description' => 'Optional case-insensitive substring filter for configuration filenames.']
        ])
    ]
);

$server = $builder->build();
$server->run(new StdioTransport());
