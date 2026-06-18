<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Mcp\Server;
use DrupalMcp\Content\Adapter\DrushAdapter;
use DrupalMcp\Content\Tools\InspectContentTypes;
use DrupalMcp\Content\Tools\InspectMediaTypes;
use DrupalMcp\Content\Tools\InspectTaxonomyModels;
use DrupalMcp\Content\Tools\InspectFieldUsage;
use DrupalMcp\Content\Tools\InspectReferenceGraph;
use DrupalMcp\Content\Tools\SummarizeEditorialModel;
use DrupalMcp\Content\Tools\InspectDisplayModes;
use DrupalMcp\Content\Tools\InspectRevisioning;
use DrupalMcp\Content\Tools\InspectTranslation;
use DrupalMcp\Content\Tools\InspectModeration;
use DrupalMcp\Content\Tools\InspectEntityTypes;
use DrupalMcp\Content\Tools\InspectBundles;
use DrupalMcp\Content\Tools\InspectFields;
use DrupalMcp\Content\Tools\InspectMenus;
use DrupalMcp\Content\Tools\InspectVocabularies;
use DrupalMcp\Content\Tools\InspectPermissions;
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
    ->setServerInfo('drupal-content', '0.1.0')
    ->build();

// Register Tools

$inspectContentTypes = new InspectContentTypes($adapter);
$server->addTool(
    callback: [$inspectContentTypes, 'execute'],
    name: 'inspect_content_types',
    description: 'Summarize node bundles and editorial settings.',
    inputSchema: SharedArgsSchema::merge([
        'bundle' => ['type' => 'string', 'description' => 'Optional node bundle to filter by.']
    ])
);

$inspectMediaTypes = new InspectMediaTypes($adapter);
$server->addTool(
    callback: [$inspectMediaTypes, 'execute'],
    name: 'inspect_media_types',
    description: 'Summarize media bundles and source plugins.',
    inputSchema: SharedArgsSchema::merge([
        'bundle' => ['type' => 'string', 'description' => 'Optional media bundle to filter by.']
    ])
);

$inspectTaxonomyModels = new InspectTaxonomyModels($adapter);
$server->addTool(
    callback: [$inspectTaxonomyModels, 'execute'],
    name: 'inspect_taxonomy_models',
    description: 'Summarize vocabularies and term architecture.',
    inputSchema: SharedArgsSchema::merge([
        'vocabulary' => ['type' => 'string', 'description' => 'Optional vocabulary to filter by.']
    ])
);

$inspectFieldUsage = new InspectFieldUsage($adapter);
$server->addTool(
    callback: [$inspectFieldUsage, 'execute'],
    name: 'inspect_field_usage',
    description: 'Query field usage across bundles with pagination.',
    inputSchema: SharedArgsSchema::merge([
        'entity_type_id' => ['type' => 'string', 'description' => 'Target entity type (e.g. node, media).'],
        'bundle' => ['type' => 'string', 'description' => 'Filter by bundle.']
    ])
);

$inspectReferenceGraph = new InspectReferenceGraph($adapter);
$server->addTool(
    callback: [$inspectReferenceGraph, 'execute'],
    name: 'inspect_reference_graph',
    description: 'Show entity reference edges between bundles (CLEANED).'
);

$summarizeEditorialModel = new SummarizeEditorialModel($adapter);
$server->addTool(
    callback: [$summarizeEditorialModel, 'execute'],
    name: 'summarize_editorial_model',
    description: 'Produce a narrative summary of the content model (BOUNDED).'
);

$inspectDisplayModes = new InspectDisplayModes($adapter);
$server->addTool(
    callback: [$inspectDisplayModes, 'execute'],
    name: 'inspect_display_modes',
    description: 'Summarize view mode and form mode usage.'
);

$inspectRevisioning = new InspectRevisioning($adapter);
$server->addTool(
    callback: [$inspectRevisioning, 'execute'],
    name: 'inspect_revisioning',
    description: 'Explain revisioning defaults and UI implications.'
);

$inspectTranslation = new InspectTranslation($adapter);
$server->addTool(
    callback: [$inspectTranslation, 'execute'],
    name: 'inspect_translation',
    description: 'Summarize translatability at entity and bundle levels.'
);

$inspectModeration = new InspectModeration($adapter);
$server->addTool(
    callback: [$inspectModeration, 'execute'],
    name: 'inspect_moderation',
    description: 'Map bundles to content moderation workflows.'
);

$inspectEntityTypes = new InspectEntityTypes($adapter);
$server->addTool(
    callback: [$inspectEntityTypes, 'execute'],
    name: 'inspect_entity_types',
    description: 'List entity type IDs, labels, providers, and high-level capabilities.',
    inputSchema: SharedArgsSchema::merge([])
);

$inspectBundles = new InspectBundles($adapter);
$server->addTool(
    callback: [$inspectBundles, 'execute'],
    name: 'inspect_bundles',
    description: 'List bundles for a given entity type.',
    inputSchema: SharedArgsSchema::merge([
        'entity_type_id' => ['type' => 'string', 'description' => 'The entity type ID (e.g. node, taxonomy_term).']
    ])
);

$inspectFields = new InspectFields($adapter);
$server->addTool(
    callback: [$inspectFields, 'execute'],
    name: 'inspect_fields',
    description: 'List fields registered on an entity.',
    inputSchema: SharedArgsSchema::merge([
        'entity_type_id' => ['type' => 'string', 'description' => 'Target entity type ID (e.g. node, media).'],
        'bundle' => ['type' => 'string', 'description' => 'Target bundle name (optional).']
    ])
);

$inspectMenus = new InspectMenus($adapter);
$server->addTool(
    callback: [$inspectMenus, 'execute'],
    name: 'inspect_menus',
    description: 'Retrieve the list of all system and custom menus.',
    inputSchema: SharedArgsSchema::merge([])
);

$inspectVocabularies = new InspectVocabularies($adapter);
$server->addTool(
    callback: [$inspectVocabularies, 'execute'],
    name: 'inspect_vocabularies',
    description: 'Retrieve the list of active taxonomy vocabularies.',
    inputSchema: SharedArgsSchema::merge([])
);

$inspectPermissions = new InspectPermissions($adapter);
$server->addTool(
    callback: [$inspectPermissions, 'execute'],
    name: 'inspect_permissions',
    description: 'Get defined user permissions and their provider modules.',
    inputSchema: SharedArgsSchema::merge([])
);

$server->run();
