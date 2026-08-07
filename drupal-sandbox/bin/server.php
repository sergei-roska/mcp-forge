<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Mcp\Server;
use Mcp\Server\Transport\StdioTransport;
use DrupalMcp\Sandbox\Adapter\SandboxAdapter;
use DrupalMcp\Sandbox\Tools\CreateSnapshot;
use DrupalMcp\Sandbox\Tools\CreateDisposableClone;
use DrupalMcp\Sandbox\Tools\RestoreDisposableClone;
use DrupalMcp\Sandbox\Tools\DestroyDisposableClone;
use DrupalMcp\Sandbox\Tools\InspectSandboxState;

// Project root resolution is lazy: the server always starts, and the root is
// auto-detected on the first tool call.
$adapter = new SandboxAdapter(null, null, $argv ?? null, __DIR__);

$container = new \Mcp\Capability\Registry\Container();

$builder = Server::builder()
    ->setServerInfo('drupal-sandbox', '0.2.0')
    ->setContainer($container);

// Every mutating tool takes `confirm`. It is deliberately not defaulted to true
// anywhere: this is the only server in the project permitted to write to a
// database, and the approval has to be an explicit act by the caller.

$createSnapshot = new CreateSnapshot($adapter);
$container->set(CreateSnapshot::class, $createSnapshot);
$builder->addTool(
    handler: [CreateSnapshot::class, 'execute'],
    name: 'create_snapshot',
    description: 'Writes an opaque database dump to the protected artifact area via Drush. Contents are never read or returned. Requires confirm: true.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'label'   => ['type' => 'string', 'description' => 'Name tag for the snapshot.'],
            'confirm' => ['type' => 'boolean', 'default' => false, 'description' => 'Explicit approval; required because the dump extracts real site data to disk.'],
        ],
    ]
);

$createDisposableClone = new CreateDisposableClone($adapter);
$container->set(CreateDisposableClone::class, $createDisposableClone);
$builder->addTool(
    handler: [CreateDisposableClone::class, 'execute'],
    name: 'create_disposable_clone',
    description: 'Creates a genuinely isolated database (separate schema, sandbox-marked and fingerprinted) identified by sandbox_id. Requires confirm: true.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'source'  => ['type' => 'string', 'default' => 'live', 'description' => "Source for the clone: 'live' to copy the site database, or a snapshot_id to import."],
            'confirm' => ['type' => 'boolean', 'default' => false, 'description' => 'Explicit approval; required because this creates a database.'],
        ],
    ]
);

$restoreDisposableClone = new RestoreDisposableClone($adapter);
$container->set(RestoreDisposableClone::class, $restoreDisposableClone);
$builder->addTool(
    handler: [RestoreDisposableClone::class, 'execute'],
    name: 'restore_disposable_clone',
    description: 'Restores only a sandbox target created and fingerprinted by this service. Refuses any database that is unmarked, unfingerprinted, or is the live site database. Requires confirm: true.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'sandbox_id'  => ['type' => 'string', 'description' => 'Target sandbox ID to restore.'],
            'snapshot_id' => ['type' => 'string', 'description' => 'Snapshot ID to restore from; omit to re-copy the live database.'],
            'confirm'     => ['type' => 'boolean', 'default' => false, 'description' => 'Explicit approval; required because this overwrites the sandbox database.'],
        ],
        'required' => ['sandbox_id'],
    ]
);

$destroyDisposableClone = new DestroyDisposableClone($adapter);
$container->set(DestroyDisposableClone::class, $destroyDisposableClone);
$builder->addTool(
    handler: [DestroyDisposableClone::class, 'execute'],
    name: 'destroy_disposable_clone',
    description: 'Drops the isolated sandbox database and removes its artifacts, with the same ownership proof as restore. Requires confirm: true.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'sandbox_id' => ['type' => 'string', 'description' => 'Target sandbox ID to destroy.'],
            'confirm'    => ['type' => 'boolean', 'default' => false, 'description' => 'Explicit approval; required because this drops a database.'],
        ],
        'required' => ['sandbox_id'],
    ]
);

$inspectSandboxState = new InspectSandboxState($adapter);
$container->set(InspectSandboxState::class, $inspectSandboxState);
$builder->addTool(
    handler: [InspectSandboxState::class, 'execute'],
    name: 'inspect_sandbox_state',
    description: 'Read-only. Reports ownership, target fingerprint, timestamps, retention, and restore eligibility, verified against the live server.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'sandbox_id' => ['type' => 'string', 'description' => 'Specific sandbox ID to inspect; omit to list all tracked sandboxes.'],
        ],
    ]
);

$server = $builder->build();
$server->run(new StdioTransport());
