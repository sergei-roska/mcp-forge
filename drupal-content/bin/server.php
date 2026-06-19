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
    description: 'List node bundles (content types) with label, revision support, and workflow assignment.',
    inputSchema: SharedArgsSchema::merge([
        'bundle' => ['type' => 'string', 'description' => 'Node bundle machine name (e.g. article, page).']
    ])
);

$inspectMediaTypes = new InspectMediaTypes($adapter);
$server->addTool(
    callback: [$inspectMediaTypes, 'execute'],
    name: 'inspect_media_types',
    description: 'List media bundles with source plugin ID and translation status.',
    inputSchema: SharedArgsSchema::merge([
        'bundle' => ['type' => 'string', 'description' => 'Media bundle machine name.']
    ])
);

$inspectTaxonomyModels = new InspectTaxonomyModels($adapter);
$server->addTool(
    callback: [$inspectTaxonomyModels, 'execute'],
    name: 'inspect_taxonomy_models',
    description: 'List taxonomy vocabularies with IDs and labels.',
    inputSchema: SharedArgsSchema::merge([
        'vocabulary' => ['type' => 'string', 'description' => 'Vocabulary machine name to filter by.']
    ])
);

$inspectFieldUsage = new InspectFieldUsage($adapter);
$server->addTool(
    callback: [$inspectFieldUsage, 'execute'],
    name: 'inspect_field_usage',
    description: 'List fields on an entity type. Without bundle returns the field map across all bundles; with bundle returns fields for that bundle only.',
    inputSchema: SharedArgsSchema::merge([
        'entity_type_id' => ['type' => 'string', 'description' => 'Entity type machine name (e.g. node, media, taxonomy_term).'],
        'bundle' => ['type' => 'string', 'description' => 'Bundle machine name to scope field lookup.']
    ])
);

$inspectReferenceGraph = new InspectReferenceGraph($adapter);
$server->addTool(
    callback: [$inspectReferenceGraph, 'execute'],
    name: 'inspect_reference_graph',
    description: 'List entity_reference, entity_reference_revisions, image, and file fields showing source bundle → target entity type and allowed target bundles.'
);

$summarizeEditorialModel = new SummarizeEditorialModel($adapter);
$server->addTool(
    callback: [$summarizeEditorialModel, 'execute'],
    name: 'summarize_editorial_model',
    description: 'Compact overview of an entity type: bundle count, top reference edges, and moderation state. Use before deeper inspection tools.'
);

$inspectDisplayModes = new InspectDisplayModes($adapter);
$server->addTool(
    callback: [$inspectDisplayModes, 'execute'],
    name: 'inspect_display_modes',
    description: 'List available view modes and form modes for an entity type and bundle.'
);

$inspectRevisioning = new InspectRevisioning($adapter);
$server->addTool(
    callback: [$inspectRevisioning, 'execute'],
    name: 'inspect_revisioning',
    description: 'Return whether an entity type is revisionable and has a revision UI handler.'
);

$inspectTranslation = new InspectTranslation($adapter);
$server->addTool(
    callback: [$inspectTranslation, 'execute'],
    name: 'inspect_translation',
    description: 'Return whether content_translation is enabled for an entity type and bundle.'
);

$inspectModeration = new InspectModeration($adapter);
$server->addTool(
    callback: [$inspectModeration, 'execute'],
    name: 'inspect_moderation',
    description: 'Return the content_moderation workflow assigned to a bundle and its available states.'
);

$inspectEntityTypes = new InspectEntityTypes($adapter);
$server->addTool(
    callback: [$inspectEntityTypes, 'execute'],
    name: 'inspect_entity_types',
    description: 'List all registered entity types with ID, label, provider module, and storage class. Use to discover valid entity_type_id values.',
    inputSchema: SharedArgsSchema::merge([])
);

$inspectBundles = new InspectBundles($adapter);
$server->addTool(
    callback: [$inspectBundles, 'execute'],
    name: 'inspect_bundles',
    description: 'List bundles for an entity type. Call before inspect_fields to discover valid bundle names.',
    inputSchema: SharedArgsSchema::merge([
        'entity_type_id' => ['type' => 'string', 'description' => 'Entity type machine name (e.g. node, taxonomy_term).']
    ])
);

$inspectFields = new InspectFields($adapter);
$server->addTool(
    callback: [$inspectFields, 'execute'],
    name: 'inspect_fields',
    description: 'List fields (name, type, label, required, translatable) for an entity type. Omit bundle to get base fields only.',
    inputSchema: SharedArgsSchema::merge([
        'entity_type_id' => ['type' => 'string', 'description' => 'Entity type machine name (e.g. node, media).'],
        'bundle' => ['type' => 'string', 'description' => 'Bundle machine name; omit to get base fields only.']
    ])
);

$inspectMenus = new InspectMenus($adapter);
$server->addTool(
    callback: [$inspectMenus, 'execute'],
    name: 'inspect_menus',
    description: 'List all registered menus with ID and label.',
    inputSchema: SharedArgsSchema::merge([])
);

$inspectVocabularies = new InspectVocabularies($adapter);
$server->addTool(
    callback: [$inspectVocabularies, 'execute'],
    name: 'inspect_vocabularies',
    description: 'List taxonomy vocabularies with vid and name.',
    inputSchema: SharedArgsSchema::merge([])
);

$inspectPermissions = new InspectPermissions($adapter);
$server->addTool(
    callback: [$inspectPermissions, 'execute'],
    name: 'inspect_permissions',
    description: 'List all user permissions with key, human label, and provider module. Supports query filter.',
    inputSchema: SharedArgsSchema::merge([])
);

$server->run();
