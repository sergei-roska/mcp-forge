<?php

namespace DrupalMcp\Sandbox\Tools;

use DrupalMcp\Sandbox\Adapter\SandboxAdapter;
use DrupalMcp\Sandbox\Support\Envelope;
use DrupalMcp\Sandbox\Support\SandboxPolicy;
use DrupalMcp\Sandbox\Support\SandboxRegistry;
use Mcp\Attribute\Schema;
use Mcp\Server\RequestContext;

/**
 * Reports ownership, target fingerprint, timestamps, retention, and restore
 * eligibility for tracked sandboxes.
 *
 * Read-only. Every eligibility flag is verified against the live server rather
 * than echoed from the metadata file, because a tracked record proves only that
 * a clone was requested, not that its schema still exists.
 */
class InspectSandboxState {
    private SandboxAdapter $adapter;

    public function __construct(SandboxAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Specific sandbox ID to inspect; omit to list all tracked sandboxes")]
        ?string $sandbox_id = null,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);

        try {
            $registry = new SandboxRegistry($this->adapter->getProjectRoot());
            $records  = $registry->allMeta();

            if ($sandbox_id !== null && $sandbox_id !== '') {
                $records = array_values(array_filter(
                    $records,
                    fn(array $r) => ($r['sandbox_id'] ?? null) === $sandbox_id
                ));
            }

            // Connection facts are needed to verify fingerprints, but the
            // containers may be down. Degrade instead of failing the listing.
            $liveDatabase = null;
            $host = null;
            $port = null;
            $connectionError = null;
            try {
                $db = $this->adapter->getDbInfo();
                $liveDatabase = (string) ($db['database'] ?? '');
                $host = (string) ($db['host'] ?? '');
                $port = (string) ($db['port'] ?? '');
            } catch (\Throwable $e) {
                $connectionError = $e->getMessage();
            }

            $items = [];
            foreach ($records as $meta) {
                $id       = (string) ($meta['sandbox_id'] ?? '');
                $database = (string) ($meta['database'] ?? '');

                $databaseExists = null;
                if ($connectionError === null) {
                    try {
                        $databaseExists = $this->adapter->databaseExists($database);
                    } catch (\Throwable $e) {
                        $databaseExists = null;
                    }
                }

                $fingerprintValid = null;
                if ($connectionError === null && $id !== '' && $database !== '') {
                    $fingerprintValid = hash_equals(
                        SandboxPolicy::fingerprint($id, $database, (string) $host, (string) $port),
                        (string) ($meta['fingerprint'] ?? '')
                    );
                }

                $markerOk = $database !== '' && str_contains($database, SandboxPolicy::MARKER);
                $isLive   = $liveDatabase !== null && strcasecmp($database, $liveDatabase) === 0;
                $expired  = isset($meta['expires_at']) && SandboxRegistry::isExpired((string) $meta['expires_at']);

                $items[] = $meta + [
                    'database_exists'      => $databaseExists,
                    'fingerprint_valid'    => $fingerprintValid,
                    'marker_valid'         => $markerOk,
                    'targets_live_database' => $isLive,
                    'expired'              => $expired,
                    'eligible_for_restore' => $databaseExists === true
                        && $fingerprintValid === true
                        && $markerOk
                        && !$isLive,
                ];
            }

            $environment = $this->adapter->detectEnvironment();
            $mutationsAllowed = in_array($environment, SandboxPolicy::allowedEnvironments(), true)
                && $liveDatabase !== null
                && !SandboxPolicy::looksProduction($liveDatabase);

            return Envelope::ok(
                'Found ' . count($items) . ' tracked sandbox record(s).',
                $items,
                [
                    'active_sandboxes'      => count($items),
                    'environment'           => $environment,
                    'live_database'         => $liveDatabase,
                    'mutations_allowed'     => $mutationsAllowed,
                    'allowed_environments'  => SandboxPolicy::allowedEnvironments(),
                    'retention_hours'       => SandboxPolicy::retentionHours(),
                    'artifact_directory'    => 'artifacts/sandbox',
                    'connection_error'      => $connectionError,
                ],
                ['tool' => 'inspect_sandbox_state']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'SANDBOX_STATE_ERROR',
                'Failed to inspect sandbox state: ' . $e->getMessage(),
                'Verify project root resolution and artifact directory permissions.'
            );
        }
    }
}
