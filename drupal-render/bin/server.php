<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Mcp\Server;
use DrupalMcp\Render\Adapter\DrushAdapter;
use DrupalMcp\Render\Tools\InspectThemeState;
use DrupalMcp\Render\Tools\InspectTemplateSuggestions;
use DrupalMcp\Render\Tools\TraceTemplateResolution;
use DrupalMcp\Render\Tools\FindPreprocessChain;
use DrupalMcp\Render\Tools\InspectRenderArray;
use DrupalMcp\Render\Tools\InspectLibraryAttachments;
use DrupalMcp\Render\Tools\InspectBlocksAndRegions;
use DrupalMcp\Render\Tools\InspectSdcComponents;
use DrupalMcp\Render\Tools\SummarizeRenderPath;
use DrupalMcp\Render\Tools\InspectThemes;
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
    ->setServerInfo('drupal-render', '0.1.0')
    ->build();

// Register Tools

$inspectThemeState = new InspectThemeState($adapter);
$server->addTool(
    callback: [$inspectThemeState, 'execute'],
    name: 'inspect_theme_state',
    description: 'Report the active front-end theme, admin theme, base theme chain, regions, and theme path.',
    inputSchema: []
);

$inspectTemplateSuggestions = new InspectTemplateSuggestions($adapter);
$server->addTool(
    callback: [$inspectTemplateSuggestions, 'execute'],
    name: 'inspect_template_suggestions',
    description: 'List all template suggestions for a given theme hook, ordered by priority.',
    inputSchema: [
        'theme_hook' => ['type' => 'string', 'description' => 'The theme hook to inspect (e.g. node, block, page)'],
    ]
);

$traceTemplateResolution = new TraceTemplateResolution($adapter);
$server->addTool(
    callback: [$traceTemplateResolution, 'execute'],
    name: 'trace_template_resolution',
    description: 'Trace how Drupal resolves a theme hook to a template file — template name, path, type, and preprocess functions.',
    inputSchema: [
        'theme_hook' => ['type' => 'string', 'description' => 'The theme hook to trace template resolution for'],
    ]
);

$findPreprocessChain = new FindPreprocessChain($adapter);
$server->addTool(
    callback: [$findPreprocessChain, 'execute'],
    name: 'find_preprocess_chain',
    description: 'List all preprocess functions registered for a theme hook in order of execution.',
    inputSchema: [
        'theme_hook' => ['type' => 'string', 'description' => 'The theme hook to find preprocess functions for'],
    ]
);

$inspectRenderArray = new InspectRenderArray($adapter);
$server->addTool(
    callback: [$inspectRenderArray, 'execute'],
    name: 'inspect_render_array',
    description: 'Build and preview the render array for a node or block entity, stripped of cache and attached metadata.',
    inputSchema: [
        'target_type' => ['type' => 'string', 'enum' => ['node', 'block'], 'description' => 'Entity type to render'],
        'target_id'   => ['type' => 'string', 'description' => 'Entity ID or machine name'],
        'view_mode'   => ['type' => 'string', 'description' => 'View mode (default: full)', 'default' => 'full'],
        'max_depth'   => ['type' => 'integer', 'description' => 'Max depth to traverse render array (default: 3)', 'default' => 3],
    ]
);

$inspectLibraryAttachments = new InspectLibraryAttachments($adapter);
$server->addTool(
    callback: [$inspectLibraryAttachments, 'execute'],
    name: 'inspect_library_attachments',
    description: 'List CSS/JS libraries and drupalSettings keys attached to a node or block render array.',
    inputSchema: [
        'target_type' => ['type' => 'string', 'enum' => ['node', 'block'], 'description' => 'Entity type'],
        'target_id'   => ['type' => 'string', 'description' => 'Entity ID or machine name'],
    ]
);

$inspectBlocksAndRegions = new InspectBlocksAndRegions($adapter);
$server->addTool(
    callback: [$inspectBlocksAndRegions, 'execute'],
    name: 'inspect_blocks_and_regions',
    description: 'List all blocks placed in the default theme, optionally filtered by region.',
    inputSchema: [
        'region' => ['type' => 'string', 'description' => 'Filter blocks by region machine name (optional)'],
    ]
);

$inspectSdcComponents = new InspectSdcComponents($adapter);
$server->addTool(
    callback: [$inspectSdcComponents, 'execute'],
    name: 'inspect_sdc_components',
    description: 'List Single Directory Components (SDC) registered in the site, or inspect a specific component by ID.',
    inputSchema: [
        'component_id' => ['type' => 'string', 'description' => 'Single Drupal Component (SDC) ID to inspect (optional)'],
    ]
);

$summarizeRenderPath = new SummarizeRenderPath($adapter);
$server->addTool(
    callback: [$summarizeRenderPath, 'execute'],
    name: 'summarize_render_path',
    description: 'One-shot summary of the full render path for a node or block: theme hook, template, preprocess count, and attached libraries.',
    inputSchema: [
        'target_type' => ['type' => 'string', 'enum' => ['node', 'block'], 'description' => 'Entity type'],
        'target_id'   => ['type' => 'string', 'description' => 'Entity ID or machine name'],
    ]
);

$inspectThemes = new InspectThemes($adapter);
$server->addTool(
    callback: [$inspectThemes, 'execute'],
    name: 'inspect_themes',
    description: 'List installed Drupal themes with machine name, human name, default/admin status, and enabled state.',
    inputSchema: SharedArgsSchema::merge([])
);

$server->run();
