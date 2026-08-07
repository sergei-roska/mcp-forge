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
 * Drops the isolated database and removes its artifacts.
 *
 * Teardown is a real DROP DATABASE, so it runs the same ownership proof as a
 * restore. Deleting only the metadata would leave the schema orphaned on the
 * server while reporting the sandbox as destroyed.
 */
class DestroyDisposableClone {
    private SandboxAdapter $adapter;

    public function __construct(SandboxAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Target sandbox ID to destroy")]
        string $sandbox_id,
        #[Schema(description: "Explicit approval. Required: this drops a database.")]
        ?bool $confirm = false,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);

        try {
            if ($error = SandboxPolicy::guardMutation($this->adapter, $confirm === true, 'destroy_disposable_clone')) {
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

            if ($error = SandboxPolicy::guardSandboxTarget($this->adapter, $meta, 'destroy')) {
                return $error;
            }

            $sandboxDatabase = (string) $meta['database'];

            $operator = new DatabaseOperator($this->adapter);
            $operator->dropDatabase($sandboxDatabase);

            $baseline = $registry->dumpPath($sandbox_id . '_baseline');
            if (file_exists($baseline)) {
                @unlink($baseline);
            }
            $registry->deleteMeta($sandbox_id);

            return Envelope::ok(
                "Destroyed sandbox {$sandbox_id} and dropped database {$sandboxDatabase}.",
                [[
                    'sandbox_id'       => $sandbox_id,
                    'database'         => $sandboxDatabase,
                    'database_dropped' => true,
                    'artifacts_removed' => true,
                    'destroyed_at'     => date('c'),
                    'status'           => 'destroyed',
                ]],
                ['sandbox_id' => $sandbox_id],
                ['tool' => 'destroy_disposable_clone']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'DESTROY_FAILED',
                'Failed to destroy sandbox clone: ' . $e->getMessage(),
                'The database may still exist; re-run after resolving the error.',
                ['sandbox_id' => $sandbox_id]
            );
        }
    }
}
