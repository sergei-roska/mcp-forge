<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Mcp\Server;
use DrupalMcp\DbOps\Adapter\PdoAdapter;
use DrupalMcp\DbOps\Tools\DebugWatchdog;
use DrupalMcp\DbOps\Tools\DebugQueueState;
use DrupalMcp\DbOps\Tools\DebugCronState;
use DrupalMcp\DbOps\Tools\DebugCacheState;
use DrupalMcp\DbOps\Tools\DebugUpdateState;
use DrupalMcp\DbOps\Tools\DebugEnvironmentSummary;
use DrupalMcp\DbOps\Tools\DebugStateSystem;
use DrupalMcp\DbOps\Tools\DebugRuntimeHealth;
use DrupalMcp\DbOps\Tools\DebugFailedOperations;
use DrupalMcp\DbOps\Tools\InspectConfigObject;
use DrupalMcp\DbOps\Tools\DiffActiveVsSync;
use DrupalMcp\DbOps\Tools\DetectConfigDrift;
use DrupalMcp\DbOps\Tools\AnalyzeConfigImpact;
use DrupalMcp\DbOps\Tools\SummarizeDeploymentRisk;
use DrupalMcp\SharedArgs\SharedArgsSchema;

$projectRoot = getenv('PROJECT_ROOT');
$drupalRoot  = getenv('DRUPAL_ROOT') ?: null;

if (!$projectRoot) {
    fwrite(STDERR, "ENV_NOT_READY: PROJECT_ROOT environment variable is required.\n");
    exit(1);
}

try {
    $adapter = new PdoAdapter($projectRoot, $drupalRoot);
} catch (\Exception $e) {
    fwrite(STDERR, "ENV_NOT_READY: " . $e->getMessage() . "\n");
    exit(1);
}

$server = Server::builder()
    ->setServerInfo('drupal-db-ops', '0.1.0')
    ->build();

// ============================================================
// Debug / operations tools (SQL-only equivalents of drupal-ops)
// ============================================================

$debugWatchdog = new DebugWatchdog($adapter);
$server->addTool(
    callback: [$debugWatchdog, 'execute'],
    name: 'debug_watchdog',
    description: 'Query the Drupal watchdog log directly via SQL with filtering by severity, type, message, and time range. No Drupal container required.',
    inputSchema: [
        'wid'      => ['type' => 'integer', 'description' => 'Specific watchdog entry ID to retrieve.'],
        'severity' => ['type' => 'string',  'description' => 'Filter by severity level (0=Emergency..7=Debug).'],
        'type'     => ['type' => 'string',  'description' => 'Filter by log type/channel.'],
        'query'    => ['type' => 'string',  'description' => 'Search string in message text.'],
        'since'    => ['type' => 'string',  'description' => 'Return entries since this datetime (e.g. 2026-01-01 or -1 hour).'],
        'until'    => ['type' => 'string',  'description' => 'Return entries until this datetime.'],
        'uid'      => ['type' => 'integer', 'description' => 'Filter by user ID.'],
        'limit'    => ['type' => 'integer', 'default' => 50, 'description' => 'Maximum number of entries to return.'],
    ]
);

$debugQueueState = new DebugQueueState($adapter);
$server->addTool(
    callback: [$debugQueueState, 'execute'],
    name: 'debug_queue_state',
    description: 'Inspect Drupal queue sizes and ages via direct SQL query on the queue table. No Drupal container required.',
    inputSchema: [
        'queue_name'             => ['type' => 'string',  'description' => 'Filter to a specific queue name.'],
        'include_claimed'        => ['type' => 'boolean', 'default' => false, 'description' => 'Include count of currently claimed (in-progress) items.'],
        'include_failed_samples' => ['type' => 'boolean', 'default' => false, 'description' => 'Include samples of failed/stale items.'],
    ]
);

$debugCronState = new DebugCronState($adapter);
$server->addTool(
    callback: [$debugCronState, 'execute'],
    name: 'debug_cron_state',
    description: 'Read cron last-run timestamp and lock state from key_value and semaphore tables via SQL. No Drupal container required.',
    inputSchema: [
        'include_recent_runs' => ['type' => 'boolean', 'default' => false, 'description' => 'Include recent cron log entries from watchdog.'],
    ]
);

$debugCacheState = new DebugCacheState($adapter);
$server->addTool(
    callback: [$debugCacheState, 'execute'],
    name: 'debug_cache_state',
    description: 'Report on cache_* bin existence and entry counts via direct SQL. No Drupal container required.',
    inputSchema: [
        'bin'                   => ['type' => 'string',  'description' => 'Filter to a specific cache bin (e.g. default, render, config).'],
        'include_size_estimate' => ['type' => 'boolean', 'default' => false, 'description' => 'Include entry count and stale count estimates.'],
        'include_stale_samples' => ['type' => 'boolean', 'default' => false, 'description' => 'Include sample stale cache CIDs.'],
    ]
);

$debugUpdateState = new DebugUpdateState($adapter);
$server->addTool(
    callback: [$debugUpdateState, 'execute'],
    name: 'debug_update_state',
    description: 'Read installed module schema versions from key_value (system.schema). Optionally scans .install files for pending update hooks. No Drupal container required.',
    inputSchema: [
        'include_pending' => ['type' => 'boolean', 'default' => false, 'description' => 'Scan .install files to detect pending update hooks (filesystem scan).'],
        'include_failed'  => ['type' => 'boolean', 'default' => false, 'description' => 'Include failed update hook detection.'],
    ]
);

$debugEnvironmentSummary = new DebugEnvironmentSummary($adapter);
$server->addTool(
    callback: [$debugEnvironmentSummary, 'execute'],
    name: 'debug_environment_summary',
    description: 'Summarize Drupal version, maintenance mode, and DB driver from PDO connection and key_value state. No Drupal container required.',
    inputSchema: [
        'include_runtime_versions' => ['type' => 'boolean', 'default' => false, 'description' => 'Include PHP version, DB driver, host, and PDO server version.'],
    ]
);

$debugStateSystem = new DebugStateSystem($adapter);
$server->addTool(
    callback: [$debugStateSystem, 'execute'],
    name: 'debug_state_system',
    description: 'Retrieve allowlisted Drupal state values from key_value (collection=state) via direct SQL. Canonical SQL implementation — see drupal-ops for Drush mirror. No Drupal container required.',
    inputSchema: [
        'keys'              => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Specific state keys to fetch.'],
        'prefix'            => ['type' => 'string', 'description' => 'Retrieve all keys with this prefix from the state collection.'],
        'allowlist_profile' => ['type' => 'string', 'description' => 'Named key profile: cron, maintenance, or update.'],
    ]
);

$debugRuntimeHealth = new DebugRuntimeHealth($adapter);
$server->addTool(
    callback: [$debugRuntimeHealth, 'execute'],
    name: 'debug_runtime_health',
    description: 'Aggregate health check across maintenance mode and cron state via SQL. Returns OK or WARNING with alerts. No Drupal container required.',
    inputSchema: [
        'include_domains'         => ['type' => 'boolean', 'default' => false, 'description' => 'Include domain-level breakdown (env, updates, cron).'],
        'include_recommendations' => ['type' => 'boolean', 'default' => false, 'description' => 'Include actionable recommendations for any alerts.'],
    ]
);

$debugFailedOperations = new DebugFailedOperations($adapter);
$server->addTool(
    callback: [$debugFailedOperations, 'execute'],
    name: 'debug_failed_operations',
    description: 'Cross-domain SQL scan for failures: watchdog errors, stale queues, and cron staleness. No Drupal container required.',
    inputSchema: [
        'since'              => ['type' => 'string',  'description' => 'Return failures since this datetime (e.g. -24 hours, 2026-01-01).'],
        'severity_threshold' => ['type' => 'integer', 'default' => 3, 'description' => 'Watchdog severity threshold (0=Emergency..3=Error).'],
        'domains'            => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Domains to scan: watchdog, queues, cron.'],
    ]
);

// ============================================================
// Config tools (SQL-only equivalents of drupal-config subset)
// ============================================================

$inspectConfigObject = new InspectConfigObject($adapter);
$server->addTool(
    callback: [$inspectConfigObject, 'execute'],
    name: 'inspect_config_object',
    description: 'Read a Drupal config object from the active config table (SQL) or config/sync files (filesystem). No Drupal container required.',
    inputSchema: [
        'config_name' => ['type' => 'string', 'description' => 'Full config name (e.g. system.site, node.type.article).', 'required' => true],
        'source'      => ['type' => 'string', 'default' => 'active', 'description' => 'Storage source: active (DB), sync (files), or both.'],
    ]
);

$diffActiveVsSync = new DiffActiveVsSync($adapter);
$server->addTool(
    callback: [$diffActiveVsSync, 'execute'],
    name: 'diff_active_vs_sync',
    description: 'Diff a single config object between the active config table (SQL) and config/sync file. No Drupal container required.',
    inputSchema: [
        'config_name'   => ['type' => 'string',  'description' => 'Full config name to diff.', 'required' => true],
        'include_patch' => ['type' => 'boolean', 'default' => false, 'description' => 'Include full data snapshot of both sides.'],
    ]
);

$detectConfigDrift = new DetectConfigDrift($adapter);
$server->addTool(
    callback: [$detectConfigDrift, 'execute'],
    name: 'detect_config_drift',
    description: 'Scan all config objects for drift between the active config table and config/sync files. No Drupal container required.',
    inputSchema: SharedArgsSchema::merge([
        'prefix' => ['type' => 'string', 'description' => 'Optional prefix to filter config names (e.g. node, field.storage).'],
    ])
);

$analyzeConfigImpact = new AnalyzeConfigImpact($adapter);
$server->addTool(
    callback: [$analyzeConfigImpact, 'execute'],
    name: 'analyze_config_impact',
    description: 'Analyze deployment impact of a config object based on SQL diff, config name patterns, and changed key analysis. No Drupal container required.',
    inputSchema: [
        'config_name' => ['type' => 'string', 'description' => 'Config object to analyze (e.g. node.type.article).', 'required' => true],
    ]
);

$summarizeDeploymentRisk = new SummarizeDeploymentRisk($adapter);
$server->addTool(
    callback: [$summarizeDeploymentRisk, 'execute'],
    name: 'summarize_deployment_risk',
    description: 'Summarize overall deployment risk by aggregating config drift results. Identifies high-risk objects. No Drupal container required.',
    inputSchema: []
);

$server->run();
