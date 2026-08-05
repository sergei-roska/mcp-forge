<?php

require_once __DIR__ . '/../vendor/autoload.php';

use DrupalMcp\Testing\Adapter\TestingAdapter;
use DrupalMcp\Testing\Tools\CollectTestArtifacts;
use DrupalMcp\Testing\Tools\DiscoverTests;
use DrupalMcp\Testing\Tools\InspectTestEnvironment;
use DrupalMcp\Testing\Tools\RunQualityChecks;
use DrupalMcp\Testing\Tools\RunTest;
use DrupalMcp\Testing\Tools\ScaffoldTestFixtures;
use DrupalMcp\Testing\Tools\ScaffoldTestSkeleton;
use DrupalMcp\Testing\Tools\SelectTestsForChangeset;
use Mcp\Server;
use Mcp\Server\Transport\StdioTransport;

$adapter = new TestingAdapter(
    projectRoot: null,
    drupalRoot: null,
    artifactRoot: null,
    argv: $argv ?? null,
    entryPoint: __DIR__
);

$container = new \Mcp\Capability\Registry\Container();
$builder = Server::builder()
    ->setServerInfo('drupal-testing', '0.1.0')
    ->setContainer($container);

$inspect = new InspectTestEnvironment($adapter);
$container->set(InspectTestEnvironment::class, $inspect);
$builder->addTool(
    handler: [InspectTestEnvironment::class, 'execute'],
    name: 'inspect_test_environment',
    description: 'Inspect independent Unit, Kernel, Functional, FunctionalJavascript, JavaScript, and quality-tool capabilities without redefining the Drupal runtime rung.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'include_quality_analyzers' => [
                'type' => 'boolean',
                'default' => true,
                'description' => 'Include configured read-only quality analyzer availability.',
            ],
        ],
    ]
);

$discover = new DiscoverTests($adapter);
$container->set(DiscoverTests::class, $discover);
$builder->addTool(
    handler: [DiscoverTests::class, 'execute'],
    name: 'discover_tests',
    description: 'Discover PHPUnit and JavaScript tests with class, method, group, level, module, and explicit source association metadata.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'include_contrib' => [
                'type' => 'boolean',
                'default' => false,
                'description' => 'Include contrib module and theme tests.',
            ],
            'include_javascript' => [
                'type' => 'boolean',
                'default' => true,
                'description' => 'Include Vitest and Jest test files.',
            ],
            'query' => ['type' => ['string', 'null'], 'description' => 'Optional case-insensitive test metadata filter.'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 100],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
        ],
    ]
);

$select = new SelectTestsForChangeset($adapter);
$container->set(SelectTestsForChangeset::class, $select);
$builder->addTool(
    handler: [SelectTestsForChangeset::class, 'execute'],
    name: 'select_tests_for_changeset',
    description: 'Select focused tests and module fallback suites from normalized changeset facts and supported reference edges, while reporting uncovered surfaces.',
    inputSchema: [
        'type' => 'object',
        'required' => ['changeset'],
        'properties' => [
            'changeset' => [
                'type' => 'array',
                'description' => 'Normalized changes with path, module, surfaces, and symbols when known.',
                'items' => ['type' => 'object'],
            ],
            'reference_edges' => [
                'type' => 'array',
                'default' => [],
                'description' => 'Supported static reference edges; dynamic or unsupported edges are reported but excluded.',
                'items' => ['type' => 'object'],
            ],
            'include_contrib' => ['type' => 'boolean', 'default' => false],
            'module_fallback' => ['type' => 'boolean', 'default' => true],
        ],
    ]
);

$scaffold = new ScaffoldTestSkeleton($adapter);
$container->set(ScaffoldTestSkeleton::class, $scaffold);
$builder->addTool(
    handler: [ScaffoldTestSkeleton::class, 'execute'],
    name: 'scaffold_test_skeleton',
    description: 'Generate a ledger-backed PHPUnit or JavaScript test skeleton. Dry-run is the default; workspace writes require write=true.',
    inputSchema: [
        'type' => 'object',
        'required' => [
            'requirement_id',
            'revision',
            'requirement_source',
            'expected_behavior',
            'test_level',
            'module',
        ],
        'properties' => [
            'requirement_id' => ['type' => 'string', 'description' => 'Stable ticket-scoped AC/FR ID.'],
            'revision' => ['type' => 'integer', 'minimum' => 1],
            'requirement_source' => ['type' => 'string'],
            'expected_behavior' => ['type' => 'string'],
            'test_level' => [
                'type' => 'string',
                'enum' => ['unit', 'kernel', 'functional', 'functional_javascript', 'javascript'],
            ],
            'module' => ['type' => 'string'],
            'actor' => ['type' => ['string', 'null']],
            'class_name' => ['type' => ['string', 'null']],
            'dependencies' => [
                'type' => 'array',
                'default' => [],
                'items' => ['oneOf' => [['type' => 'string'], ['type' => 'object']]],
            ],
            'write' => ['type' => 'boolean', 'default' => false],
            'output_path' => ['type' => ['string', 'null']],
            'overwrite' => ['type' => 'boolean', 'default' => false],
        ],
    ]
);

$fixtures = new ScaffoldTestFixtures($adapter);
$container->set(ScaffoldTestFixtures::class, $fixtures);
$builder->addTool(
    handler: [ScaffoldTestFixtures::class, 'execute'],
    name: 'scaffold_test_fixtures',
    description: 'Generate entity and account fixture code from drupal-content evidence without creating live content.',
    inputSchema: [
        'type' => 'object',
        'required' => ['requirement_id', 'revision', 'entity_type', 'bundle', 'content_evidence'],
        'properties' => [
            'requirement_id' => ['type' => 'string'],
            'revision' => ['type' => 'integer', 'minimum' => 1],
            'entity_type' => ['type' => 'string'],
            'bundle' => ['type' => 'string'],
            'content_evidence' => ['type' => 'object'],
            'values' => ['type' => 'object', 'default' => (object) []],
            'actor_evidence' => ['type' => 'object', 'default' => (object) []],
        ],
    ]
);

$runTest = new RunTest($adapter);
$container->set(RunTest::class, $runTest);
$builder->addTool(
    handler: [RunTest::class, 'execute'],
    name: 'run_test',
    description: 'Run an allowlisted PHPUnit, Vitest, or Jest target and return a test_run_id plus normalized technical execution outcome.',
    inputSchema: [
        'type' => 'object',
        'required' => ['test_level', 'selector'],
        'properties' => [
            'test_level' => [
                'type' => 'string',
                'enum' => ['unit', 'kernel', 'functional', 'functional_javascript', 'javascript'],
            ],
            'selector' => [
                'type' => 'string',
                'description' => 'Existing project-relative test file or directory.',
            ],
            'filter' => ['type' => ['string', 'null']],
            'group' => ['type' => ['string', 'null']],
            'timeout_seconds' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 900, 'default' => 120],
            'validation_run_id' => ['type' => ['string', 'null']],
            'random_seed' => ['type' => ['integer', 'null']],
        ],
    ]
);

$quality = new RunQualityChecks($adapter);
$container->set(RunQualityChecks::class, $quality);
$builder->addTool(
    handler: [RunQualityChecks::class, 'execute'],
    name: 'run_quality_checks',
    description: 'Run configured read-only quality checks without autofix and separate changed-scope findings from affected existing findings.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'checks' => [
                'type' => 'array',
                'default' => [],
                'items' => [
                    'type' => 'string',
                    'enum' => [
                        'phpcs',
                        'phpstan',
                        'drupal_check',
                        'rector_dry_run',
                        'twig_cs',
                        'eslint',
                        'stylelint',
                        'composer_validate',
                        'composer_audit',
                    ],
                ],
            ],
            'paths' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'string']],
            'changed_paths' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'string']],
            'timeout_seconds' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 900, 'default' => 180],
            'validation_run_id' => ['type' => ['string', 'null']],
        ],
    ]
);

$collect = new CollectTestArtifacts($adapter);
$container->set(CollectTestArtifacts::class, $collect);
$builder->addTool(
    handler: [CollectTestArtifacts::class, 'execute'],
    name: 'collect_test_artifacts',
    description: 'Collect the bounded artifact manifest for one test_run_id and explicitly report unavailable artifact sources.',
    inputSchema: [
        'type' => 'object',
        'required' => ['test_run_id'],
        'properties' => [
            'test_run_id' => ['type' => 'string'],
            'include_contents' => ['type' => 'boolean', 'default' => false],
            'max_chars' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100000, 'default' => 20000],
        ],
    ]
);

$server = $builder->build();
$server->run(new StdioTransport());
