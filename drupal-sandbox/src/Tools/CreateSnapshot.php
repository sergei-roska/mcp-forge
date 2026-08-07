<?php

namespace DrupalMcp\Sandbox\Tools;

use DrupalMcp\Sandbox\Adapter\SandboxAdapter;
use DrupalMcp\Sandbox\Support\Envelope;
use DrupalMcp\Sandbox\Support\SandboxPolicy;
use DrupalMcp\Sandbox\Support\SandboxRegistry;
use Mcp\Attribute\Schema;
use Mcp\Server\RequestContext;

/**
 * Writes an opaque database dump to the protected artifact area.
 *
 * The dump is never read back or returned: only its identifier, size, and
 * retention deadline are reported.
 */
class CreateSnapshot {
    private SandboxAdapter $adapter;

    public function __construct(SandboxAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Name tag for the snapshot")]
        ?string $label = 'manual-snapshot',
        #[Schema(description: "Explicit approval. Required: writing a dump extracts real data to disk.")]
        ?bool $confirm = false,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);

        try {
            // A dump materialises production-shaped data on disk, so it passes
            // the same environment/production gates as a schema mutation.
            if ($error = SandboxPolicy::guardMutation($this->adapter, $confirm === true, 'create_snapshot')) {
                return $error;
            }

            $registry = new SandboxRegistry($this->adapter->getProjectRoot());
            $registry->ensureDirectory();

            $snapshotId = 'snap_' . bin2hex(random_bytes(4)) . '_' . date('Ymd_His');
            $hostPath   = $registry->dumpPath($snapshotId);

            $process = $this->adapter->runDrush([
                'sql-dump',
                '--result-file=' . $this->adapter->containerPath($hostPath),
            ]);

            if (!$process->isSuccessful() || !file_exists($hostPath)) {
                return Envelope::error(
                    'SNAPSHOT_FAILED',
                    'Database dump failed: ' . trim($process->getErrorOutput() ?: $process->getOutput()),
                    'Verify Drush and database connectivity in the target environment.',
                    ['label' => $label]
                );
            }

            $registry->protectFile($hostPath);

            $db        = $this->adapter->getDbInfo();
            $createdAt = date('c');
            $retention = SandboxPolicy::retentionHours();

            return Envelope::ok(
                "Created database snapshot {$snapshotId}.",
                [[
                    'snapshot_id'     => $snapshotId,
                    'label'           => $label,
                    'artifact_path'   => $registry->relative($hostPath),
                    'bytes'           => filesize($hostPath) ?: 0,
                    'source_database' => $db['database'] ?? null,
                    'environment'     => $this->adapter->detectEnvironment(),
                    'created_at'      => $createdAt,
                    'expires_at'      => SandboxRegistry::expiresAt($createdAt, $retention),
                    'retention_hours' => $retention,
                    'contains_site_data' => true,
                ]],
                ['snapshot_id' => $snapshotId],
                ['tool' => 'create_snapshot']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'SNAPSHOT_ERROR',
                'Snapshot failed: ' . $e->getMessage(),
                'Check database credentials and artifact directory permissions.'
            );
        }
    }
}
