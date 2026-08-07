<?php

namespace DrupalMcp\Sandbox\Tools;

use DrupalMcp\Sandbox\Adapter\SandboxAdapter;
use DrupalMcp\Sandbox\Support\DatabaseOperator;
use DrupalMcp\Sandbox\Support\Envelope;
use DrupalMcp\Sandbox\Support\SandboxPolicy;
use DrupalMcp\Sandbox\Support\SandboxRegistry;
use Mcp\Attribute\Schema;
use Mcp\Server\RequestContext;

/**
 * Creates a genuinely isolated database identified by sandbox_id.
 *
 * The clone is a separate schema on the same server, named with the sandbox
 * marker and fingerprinted against the connection it was created for. Nothing
 * downstream may write to a database that did not come out of this tool.
 */
class CreateDisposableClone {
    private SandboxAdapter $adapter;

    public function __construct(SandboxAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Source for the clone: 'live' to copy the site database, or a snapshot_id to import")]
        ?string $source = 'live',
        #[Schema(description: "Explicit approval. Required: this creates a database.")]
        ?bool $confirm = false,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);

        $sandboxDatabase = null;
        $operator = null;

        try {
            if ($error = SandboxPolicy::guardMutation($this->adapter, $confirm === true, 'create_disposable_clone')) {
                return $error;
            }

            $source   = $source ?: 'live';
            $registry = new SandboxRegistry($this->adapter->getProjectRoot());
            $registry->ensureDirectory();

            $db           = $this->adapter->getDbInfo();
            $liveDatabase = (string) ($db['database'] ?? '');
            if ($liveDatabase === '') {
                return Envelope::error(
                    'SANDBOX_SOURCE_UNKNOWN',
                    'Could not determine the site database name from settings.php.',
                    'Verify the $databases definition.'
                );
            }

            $sandboxId       = 'sandbox_' . bin2hex(random_bytes(6));
            $sandboxDatabase = SandboxPolicy::sandboxDatabaseName($liveDatabase, $sandboxId);

            if ($this->adapter->databaseExists($sandboxDatabase)) {
                return Envelope::error(
                    'SANDBOX_ALREADY_EXISTS',
                    "Database {$sandboxDatabase} already exists.",
                    'Retry to obtain a new sandbox_id.',
                    ['database' => $sandboxDatabase]
                );
            }

            // Resolve the source before creating anything, so a bad snapshot_id
            // does not leave an empty schema behind.
            $dumpPath = null;
            if ($source !== 'live') {
                $dumpPath = $registry->dumpPath($source);
                if (!file_exists($dumpPath)) {
                    return Envelope::error(
                        'SNAPSHOT_NOT_FOUND',
                        "Snapshot {$source} not found in the artifact area.",
                        'List available snapshots with inspect_sandbox_state.',
                        ['snapshot_id' => $source]
                    );
                }
            }

            $operator = new DatabaseOperator($this->adapter);
            $operator->createDatabase($sandboxDatabase);

            $copy = $dumpPath === null
                ? $operator->copyTables($liveDatabase, $sandboxDatabase)
                : $operator->importScript($sandboxDatabase, $dumpPath);

            $createdAt = date('c');
            $retention = SandboxPolicy::retentionHours();

            $meta = [
                'sandbox_id'      => $sandboxId,
                'database'        => $sandboxDatabase,
                'live_database'   => $liveDatabase,
                'source'          => $source,
                'environment'     => $this->adapter->detectEnvironment(),
                'host'            => (string) ($db['host'] ?? ''),
                'port'            => (string) ($db['port'] ?? ''),
                'fingerprint'     => SandboxPolicy::fingerprint(
                    $sandboxId,
                    $sandboxDatabase,
                    (string) ($db['host'] ?? ''),
                    (string) ($db['port'] ?? '')
                ),
                'created_at'      => $createdAt,
                'expires_at'      => SandboxRegistry::expiresAt($createdAt, $retention),
                'retention_hours' => $retention,
                'status'          => 'active',
                'copy_result'     => $copy,
            ];

            $registry->writeMeta($sandboxId, $meta);

            return Envelope::ok(
                "Created isolated sandbox {$sandboxId} in database {$sandboxDatabase}.",
                [$meta],
                ['sandbox_id' => $sandboxId, 'database' => $sandboxDatabase],
                ['tool' => 'create_disposable_clone']
            );
        } catch (\Throwable $e) {
            // Never leave a half-built schema: it would be untracked and
            // indistinguishable from a real clone on the next run.
            if ($sandboxDatabase !== null && $operator !== null) {
                try {
                    $operator->dropDatabase($sandboxDatabase);
                } catch (\Throwable $cleanupError) {
                    return Envelope::error(
                        'CLONE_CREATE_FAILED_DIRTY',
                        'Clone creation failed and cleanup also failed: ' . $e->getMessage(),
                        "Manually drop database {$sandboxDatabase}.",
                        ['database' => $sandboxDatabase, 'cleanup_error' => $cleanupError->getMessage()]
                    );
                }
            }

            return Envelope::error(
                'CLONE_CREATE_FAILED',
                'Failed to create disposable clone: ' . $e->getMessage(),
                'Verify the database user may CREATE DATABASE on this server.',
                ['source' => $source]
            );
        }
    }
}
