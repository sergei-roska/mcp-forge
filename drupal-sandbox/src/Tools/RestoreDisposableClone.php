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
 * Restores a sandbox clone, and only a sandbox clone.
 *
 * The target must be recorded in the registry, carry the sandbox marker,
 * differ from the site's own database, and match the fingerprint taken when it
 * was created. Any one of those failing aborts before a single statement runs.
 */
class RestoreDisposableClone {
    private SandboxAdapter $adapter;

    public function __construct(SandboxAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Target sandbox ID to restore")]
        string $sandbox_id,
        #[Schema(description: "Snapshot ID to restore from; omit to re-copy the live database")]
        ?string $snapshot_id = null,
        #[Schema(description: "Explicit approval. Required: this overwrites the sandbox database.")]
        ?bool $confirm = false,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);

        try {
            if ($error = SandboxPolicy::guardMutation($this->adapter, $confirm === true, 'restore_disposable_clone')) {
                return $error;
            }

            $registry = new SandboxRegistry($this->adapter->getProjectRoot());
            $meta = $registry->readMeta($sandbox_id);

            if ($meta === null) {
                return Envelope::error(
                    'SANDBOX_NOT_FOUND',
                    "Sandbox clone {$sandbox_id} is not tracked by this service.",
                    'List tracked sandboxes with inspect_sandbox_state.',
                    ['sandbox_id' => $sandbox_id]
                );
            }

            if ($error = SandboxPolicy::guardSandboxTarget($this->adapter, $meta, 'restore')) {
                return $error;
            }

            $sandboxDatabase = (string) $meta['database'];
            if (!$this->adapter->databaseExists($sandboxDatabase)) {
                return Envelope::error(
                    'SANDBOX_DATABASE_MISSING',
                    "Tracked database {$sandboxDatabase} no longer exists.",
                    'Destroy the stale record and create a new clone.',
                    ['sandbox_id' => $sandbox_id, 'database' => $sandboxDatabase]
                );
            }

            $dumpPath = null;
            if ($snapshot_id !== null && $snapshot_id !== '') {
                $dumpPath = $registry->dumpPath($snapshot_id);
                if (!file_exists($dumpPath)) {
                    return Envelope::error(
                        'SNAPSHOT_NOT_FOUND',
                        "Snapshot {$snapshot_id} not found in the artifact area.",
                        'Verify the snapshot_id.',
                        ['snapshot_id' => $snapshot_id]
                    );
                }
            }

            $operator = new DatabaseOperator($this->adapter);

            // Reset to an empty schema first: restoring over existing tables
            // would merge two states rather than reproduce the source.
            $operator->truncateDatabase($sandboxDatabase);

            $result = $dumpPath === null
                ? $operator->copyTables((string) $meta['live_database'], $sandboxDatabase)
                : $operator->importScript($sandboxDatabase, $dumpPath);

            $meta['status']        = 'restored';
            $meta['restored_at']   = date('c');
            $meta['restored_from'] = $dumpPath === null ? 'live' : $snapshot_id;
            $meta['copy_result']   = $result;
            $registry->writeMeta($sandbox_id, $meta);

            return Envelope::ok(
                "Restored sandbox {$sandbox_id} into isolated database {$sandboxDatabase}.",
                [$meta],
                ['sandbox_id' => $sandbox_id, 'database' => $sandboxDatabase],
                ['tool' => 'restore_disposable_clone']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'RESTORE_FAILED',
                'Failed to restore sandbox clone: ' . $e->getMessage(),
                'The sandbox database may be partially populated; restore again or destroy it.',
                ['sandbox_id' => $sandbox_id]
            );
        }
    }
}
