<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Mcp\Server;
use Mcp\Server\Transport\StdioTransport;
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

$container = new \Mcp\Capability\Registry\Container();

$builder = Server::builder()
    ->setServerInfo('drupal-config', '0.1.0')
    ->setContainer($container);

// Register Tools
$inspectConfigObject = new InspectConfigObject($adapter);
$container->set(InspectConfigObject::class, $inspectConfigObject);
$builder->addTool(
    [InspectConfigObject::class, 'execute'],
    'inspect_config_object',
    'Read a specific configuration object from active storage, sync directory, or both.'
);

$traceConfigDependencies = new TraceConfigDependencies($adapter);
$container->set(TraceConfigDependencies::class, $traceConfigDependencies);
$builder->addTool(
    [TraceConfigDependencies::class, 'execute'],
    'trace_config_dependencies',
    'Trace dependencies (what it requires) and dependents (what requires it) for a configuration object.'
);

$findConfigOwner = new FindConfigOwner($adapter);
$container->set(FindConfigOwner::class, $findConfigOwner);
$builder->addTool(
    [FindConfigOwner::class, 'execute'],
    'find_config_owner',
    'Identify which module or theme provides the default/installation configuration file for a given config object.'
);

$analyzeConfigImpact = new AnalyzeConfigImpact($adapter);
$container->set(AnalyzeConfigImpact::class, $analyzeConfigImpact);
$builder->addTool(
    [AnalyzeConfigImpact::class, 'execute'],
    'analyze_config_impact',
    'Analyze deployment risks, affected domains, and dependents for a configuration object before importing changes.'
);

$inspectConfigSplitState = new InspectConfigSplitState($adapter);
$container->set(InspectConfigSplitState::class, $inspectConfigSplitState);
$builder->addTool(
    [InspectConfigSplitState::class, 'execute'],
    'inspect_config_split_state',
    'List config splits (config_split entities) with their status (active/inactive) and split configuration files.'
);

$inspectRecipeState = new InspectRecipeState($adapter);
$container->set(InspectRecipeState::class, $inspectRecipeState);
$builder->addTool(
    [InspectRecipeState::class, 'execute'],
    'inspect_recipe_state',
    'Check status, managed configurations, and drift state of applied Drupal Recipes.'
);

$summarizeDeploymentRisk = new SummarizeDeploymentRisk($adapter);
$container->set(SummarizeDeploymentRisk::class, $summarizeDeploymentRisk);
$builder->addTool(
    [SummarizeDeploymentRisk::class, 'execute'],
    'summarize_deployment_risk',
    'Generate a risk report of unexported configuration changes (drifts) and active splits before deployment.'
);

$debugStateSystem = new DebugStateSystem($adapter);
$container->set(DebugStateSystem::class, $debugStateSystem);
$builder->addTool(
    [DebugStateSystem::class, 'execute'],
    'debug_state_system',
    'Read key-value data from the Drupal State system for specific allowed keys or profiles. Mirrored for availability in config context; canonical SQL impl lives in drupal-db-ops.'
);

$diffActiveVsSync = new DiffActiveVsSync($adapter);
$container->set(DiffActiveVsSync::class, $diffActiveVsSync);
$builder->addTool(
    [DiffActiveVsSync::class, 'execute'],
    'diff_active_vs_sync',
    'Compare active configuration in the database with the configuration file in sync directory.'
);

$detectConfigDrift = new DetectConfigDrift($adapter);
$container->set(DetectConfigDrift::class, $detectConfigDrift);
$builder->addTool(
    handler: [DetectConfigDrift::class, 'execute'],
    name: 'detect_config_drift',
    description: 'Scan and list all configuration objects whose active database state differs from the sync directory files.',
    inputSchema: [
        'type' => 'object',
        'properties' => SharedArgsSchema::merge([
            'prefix' => ['type' => 'string', 'description' => 'Filter results to configuration objects starting with this prefix.']
        ])
    ]
);

$server = $builder->build();
$server->run(new StdioTransport());
