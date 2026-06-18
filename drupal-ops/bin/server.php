<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Mcp\Server;
use DrupalMcp\Ops\Adapter\DrushAdapter;
use DrupalMcp\Ops\Tools\DebugWatchdog;
use DrupalMcp\Ops\Tools\DebugQueueState;
use DrupalMcp\Ops\Tools\DebugCronState;
use DrupalMcp\Ops\Tools\DebugCacheState;
use DrupalMcp\Ops\Tools\DebugUpdateState;
use DrupalMcp\Ops\Tools\DebugEnvironmentSummary;
use DrupalMcp\Ops\Tools\DebugStateSystem;
use DrupalMcp\Ops\Tools\DebugRuntimeHealth;
use DrupalMcp\Ops\Tools\DebugFailedOperations;
use DrupalMcp\Ops\Tools\InspectModules;
use DrupalMcp\Ops\Tools\InspectServices;
use DrupalMcp\Ops\Tools\InspectPlugins;
use DrupalMcp\Ops\Tools\InspectRoutes;
use DrupalMcp\Ops\Tools\SearchRuntimeObjects;
use DrupalMcp\SharedArgs\SharedArgsSchema;

$projectRoot = getenv('PROJECT_ROOT');
$drupalRoot = getenv('DRUPAL_ROOT') ?: null;
if (!$projectRoot) {
    fwrite(STDERR, "ENV_NOT_READY: PROJECT_ROOT environment variable is required.\n");
    exit(1);
}

try {
    $adapter = new DrushAdapter($projectRoot, $drupalRoot);
} catch (\Exception $e) {
    fwrite(STDERR, "ENV_NOT_READY: " . $e->getMessage() . "\n");
    exit(1);
}

$server = Server::builder()
    ->setServerInfo('drupal-ops', '0.1.0')
    ->build();

// Register Tools

$debugWatchdog = new DebugWatchdog($adapter);
$server->addTool(
    callback: [$debugWatchdog, 'execute'],
    name: 'debug_watchdog',
    description: 'Query the Drupal watchdog log with filtering by severity, type, message, and time range.',
    inputSchema: [
        'wid'        => ['type' => 'integer', 'description' => 'Specific watchdog entry ID to retrieve.'],
        'severity'   => ['type' => 'string', 'description' => 'Filter by severity level (0=Emergency..7=Debug).'],
        'type'       => ['type' => 'string', 'description' => 'Filter by log type/channel.'],
        'query'      => ['type' => 'string', 'description' => 'Search string in message text.'],
        'since'      => ['type' => 'string', 'description' => 'Return entries since this datetime (e.g. 2026-01-01 or -1 hour).'],
        'until'      => ['type' => 'string', 'description' => 'Return entries until this datetime.'],
        'request_id' => ['type' => 'string', 'description' => 'Filter by request ID.'],
        'uid'        => ['type' => 'integer', 'description' => 'Filter by user ID.'],
        'limit'      => ['type' => 'integer', 'default' => 50, 'description' => 'Maximum number of entries to return.'],
    ]
);

$debugQueueState = new DebugQueueState($adapter);
$server->addTool(
    callback: [$debugQueueState, 'execute'],
    name: 'debug_queue_state',
    description: 'Inspect Drupal queue sizes, ages, and claimed item counts.',
    inputSchema: [
        'queue_name'             => ['type' => 'string', 'description' => 'Filter to a specific queue name.'],
        'include_claimed'        => ['type' => 'boolean', 'default' => false, 'description' => 'Include count of currently claimed (in-progress) items.'],
        'include_failed_samples' => ['type' => 'boolean', 'default' => false, 'description' => 'Include samples of failed/stale items.'],
    ]
);

$debugCronState = new DebugCronState($adapter);
$server->addTool(
    callback: [$debugCronState, 'execute'],
    name: 'debug_cron_state',
    description: 'Check cron last-run timestamp, status, and whether cron is currently locked.',
    inputSchema: [
        'include_recent_runs' => ['type' => 'boolean', 'default' => false, 'description' => 'Include recent cron run log entries.'],
    ]
);

$debugCacheState = new DebugCacheState($adapter);
$server->addTool(
    callback: [$debugCacheState, 'execute'],
    name: 'debug_cache_state',
    description: 'Report on cache bin existence, entry counts, and stale entry ratios.',
    inputSchema: [
        'bin'                   => ['type' => 'string', 'description' => 'Filter to a specific cache bin (e.g. default, render, config).'],
        'include_size_estimate' => ['type' => 'boolean', 'default' => false, 'description' => 'Include entry count and stale count estimates (more expensive).'],
        'include_stale_samples' => ['type' => 'boolean', 'default' => false, 'description' => 'Include samples of stale/invalidated entries.'],
    ]
);

$debugUpdateState = new DebugUpdateState($adapter);
$server->addTool(
    callback: [$debugUpdateState, 'execute'],
    name: 'debug_update_state',
    description: 'Detect pending schema and entity definition updates.',
    inputSchema: [
        'include_pending' => ['type' => 'boolean', 'default' => false, 'description' => 'Include details of pending update hooks.'],
        'include_failed'  => ['type' => 'boolean', 'default' => false, 'description' => 'Include details of failed update hooks.'],
    ]
);

$debugEnvironmentSummary = new DebugEnvironmentSummary($adapter);
$server->addTool(
    callback: [$debugEnvironmentSummary, 'execute'],
    name: 'debug_environment_summary',
    description: 'Summarize Drupal version, maintenance mode, PHP version, and DB driver.',
    inputSchema: [
        'include_runtime_versions' => ['type' => 'boolean', 'default' => false, 'description' => 'Include PHP version, DB driver, and cache backend info.'],
    ]
);

$debugStateSystem = new DebugStateSystem($adapter);
$server->addTool(
    callback: [$debugStateSystem, 'execute'],
    name: 'debug_state_system',
    description: 'Retrieve Drupal state values by key, prefix, or named profile (cron, maintenance, update).',
    inputSchema: [
        'keys'              => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Specific state keys to fetch.'],
        'prefix'            => ['type' => 'string', 'description' => 'Retrieve matching key prefixes.'],
        'allowlist_profile' => ['type' => 'string', 'description' => 'Key profiles (e.g. cron, maintenance, update).'],
    ]
);

$debugRuntimeHealth = new DebugRuntimeHealth($adapter);
$server->addTool(
    callback: [$debugRuntimeHealth, 'execute'],
    name: 'debug_runtime_health',
    description: 'Aggregate health check across cron, updates, maintenance mode, and DB driver. Returns OK or WARNING with alerts.',
    inputSchema: [
        'include_domains'        => ['type' => 'boolean', 'default' => false, 'description' => 'Include domain-level breakdown (env, updates, cron).'],
        'include_recommendations' => ['type' => 'boolean', 'default' => false, 'description' => 'Include actionable recommendations for any alerts.'],
    ]
);

$debugFailedOperations = new DebugFailedOperations($adapter);
$server->addTool(
    callback: [$debugFailedOperations, 'execute'],
    name: 'debug_failed_operations',
    description: 'Cross-domain scan for failures: watchdog errors, stale queues, pending updates, and cron staleness.',
    inputSchema: [
        'since'              => ['type' => 'string', 'description' => 'Return failures since this datetime (e.g. -24 hours, 2026-01-01).'],
        'severity_threshold' => ['type' => 'integer', 'default' => 3, 'description' => 'Watchdog severity threshold (0=Emergency..3=Error).'],
        'domains'            => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Domains to scan: watchdog, queues, updates, cron.'],
    ]
);

$inspectModules = new InspectModules($adapter);
$server->addTool(
    callback: [$inspectModules, 'execute'],
    name: 'inspect_modules',
    description: 'List enabled Drupal modules with machine name, human name, and version.',
    inputSchema: SharedArgsSchema::merge([])
);

$inspectServices = new InspectServices($adapter);
$server->addTool(
    callback: [$inspectServices, 'execute'],
    name: 'inspect_services',
    description: 'List registered Drupal services with their IDs and class names.',
    inputSchema: [
        'limit'  => ['type' => 'integer', 'default' => 50, 'description' => 'Maximum number of services to return.'],
        'offset' => ['type' => 'integer', 'description' => 'Offset for pagination.'],
        'query'  => ['type' => 'string', 'description' => 'Filter services by ID substring or retrieve exact service by full ID.'],
    ]
);

$inspectPlugins = new InspectPlugins($adapter);
$server->addTool(
    callback: [$inspectPlugins, 'execute'],
    name: 'inspect_plugins',
    description: 'List registered Drupal plugins across block, filter, condition, and queue worker types.',
    inputSchema: SharedArgsSchema::merge([])
);

$inspectRoutes = new InspectRoutes($adapter);
$server->addTool(
    callback: [$inspectRoutes, 'execute'],
    name: 'inspect_routes',
    description: 'List or look up Drupal routes by name, path substring, or exact path match.',
    inputSchema: [
        'limit'  => ['type' => 'integer', 'default' => 50, 'description' => 'Maximum number of routes to return.'],
        'offset' => ['type' => 'integer', 'description' => 'Offset for pagination.'],
        'query'  => ['type' => 'string', 'description' => 'Filter by route name substring, path substring, or exact path (starting with /).'],
    ]
);

$searchRuntimeObjects = new SearchRuntimeObjects($adapter);
$server->addTool(
    callback: [$searchRuntimeObjects, 'execute'],
    name: 'search_runtime_objects',
    description: 'Cross-search entity types, modules, and routes by a single query string.',
    inputSchema: [
        'query' => ['type' => 'string', 'description' => 'Search term to match across entity types, modules, and routes.', 'required' => true],
    ]
);

$server->run();
