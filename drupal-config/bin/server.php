<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Mcp\Server;
use DrupalMcp\Config\Adapter\DrushAdapter;
use DrupalMcp\Config\Tools\InspectConfigObject;
use DrupalMcp\Config\Tools\TraceConfigDependencies;
use DrupalMcp\Config\Tools\FindConfigOwner;
use DrupalMcp\Config\Tools\AnalyzeConfigImpact;
use DrupalMcp\Config\Tools\InspectConfigSplitState;
use DrupalMcp\Config\Tools\InspectRecipeState;
use DrupalMcp\Config\Tools\SummarizeDeploymentRisk;
use DrupalMcp\Config\Tools\DebugStateSystem;
use DrupalMcp\Config\Tools\DiffActiveVsSync;
use DrupalMcp\Config\Tools\DetectConfigDrift;
use DrupalMcp\SharedArgs\SharedArgsSchema;

$projectRoot = getenv('PROJECT_ROOT');
if (!$projectRoot) {
    fwrite(STDERR, "ENV_NOT_READY: PROJECT_ROOT environment variable is required.\n");
    exit(1);
}

try {
    $adapter = new DrushAdapter($projectRoot);
} catch (\Exception $e) {
    fwrite(STDERR, "ENV_NOT_READY: " . $e->getMessage() . "\n");
    exit(1);
}

$server = Server::builder()
    ->setServerInfo('drupal-config', '0.1.0')
    ->build();

// Register Tools
$inspectConfigObject = new InspectConfigObject($adapter);
$server->addTool(
    [$inspectConfigObject, 'execute'],
    'inspect_config_object',
    'Read configuration objects from active storage (database) or sync directory (files) with noise reduction.'
);

$traceConfigDependencies = new TraceConfigDependencies($adapter);
$server->addTool(
    [$traceConfigDependencies, 'execute'],
    'trace_config_dependencies',
    'Determine direct and transitive dependencies of a configuration object.'
);

$findConfigOwner = new FindConfigOwner($adapter);
$server->addTool(
    [$findConfigOwner, 'execute'],
    'find_config_owner',
    'Trace which module, theme, or installation profile provides the default schema for a configuration object.'
);

$analyzeConfigImpact = new AnalyzeConfigImpact($adapter);
$server->addTool(
    [$analyzeConfigImpact, 'execute'],
    'analyze_config_impact',
    'Analyze the risks and impacts of deploying changes to a specific configuration object.'
);

$inspectConfigSplitState = new InspectConfigSplitState($adapter);
$server->addTool(
    [$inspectConfigSplitState, 'execute'],
    'inspect_config_split_state',
    'Query active configuration splits and determine which splits are currently enabled.'
);

$inspectRecipeState = new InspectRecipeState($adapter);
$server->addTool(
    [$inspectRecipeState, 'execute'],
    'inspect_recipe_state',
    'Summarize applied Drupal Recipes and their configuration states.'
);

$summarizeDeploymentRisk = new SummarizeDeploymentRisk($adapter);
$server->addTool(
    [$summarizeDeploymentRisk, 'execute'],
    'summarize_deployment_risk',
    'Provide a high-level narrative summary of configuration delta risks before deployment.'
);

$debugStateSystem = new DebugStateSystem($adapter);
$server->addTool(
    [$debugStateSystem, 'execute'],
    'debug_state_system',
    'Retrieve allowlisted key-value state values. Mirrored from drupal-db-ops for availability in config context.'
);

$diffActiveVsSync = new DiffActiveVsSync($adapter);
$server->addTool(
    [$diffActiveVsSync, 'execute'],
    'diff_active_vs_sync',
    'Compare active configuration in the database against synchronized files.'
);

$detectConfigDrift = new DetectConfigDrift($adapter);
$server->addTool(
    callback: [$detectConfigDrift, 'execute'],
    name: 'detect_config_drift',
    description: 'List all configuration objects where the active configuration differs from the synchronization files.',
    inputSchema: SharedArgsSchema::merge([
        'prefix' => ['type' => 'string', 'description' => 'Optional prefix filter for configuration names']
    ])
);

$server->run();
