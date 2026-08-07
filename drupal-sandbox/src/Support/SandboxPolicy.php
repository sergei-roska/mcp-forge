<?php

namespace DrupalMcp\Sandbox\Support;

use DrupalMcp\Sandbox\Adapter\SandboxAdapter;

/**
 * Safety boundary for every mutating sandbox operation.
 *
 * The sandbox server is the only server in this project allowed to write to a
 * database, so the guarantees it claims have to be enforced here rather than
 * described in a tool description. Four independent gates must all pass before
 * any DDL runs: explicit confirmation, environment allowlisting, target
 * locality, and a non-production target. A restore or destroy additionally has
 * to prove the target was created by this service (fingerprint) and is not the
 * site's own database.
 */
class SandboxPolicy {

    /** Infix that marks a database as sandbox-owned. */
    public const MARKER = '_sb_';

    public const ENV_ALLOWLIST       = 'DRUPAL_SANDBOX_ALLOWED_ENVIRONMENTS';
    public const ENV_ALLOWED_HOSTS   = 'DRUPAL_SANDBOX_ALLOWED_HOSTS';
    public const ENV_RETENTION_HOURS = 'DRUPAL_SANDBOX_RETENTION_HOURS';

    private const DEFAULT_ENVIRONMENTS = ['lando', 'ddev'];
    private const DEFAULT_HOSTS        = ['127.0.0.1', 'localhost', '::1'];

    /**
     * A bare "local" environment is not allowlisted by default: it is the one
     * case where the configured database could be anything at all, including a
     * shared or production instance.
     */
    public static function allowedEnvironments(): array {
        $raw = getenv(self::ENV_ALLOWLIST);
        if ($raw === false || trim($raw) === '') {
            return self::DEFAULT_ENVIRONMENTS;
        }
        return array_values(array_filter(array_map('trim', explode(',', strtolower($raw)))));
    }

    public static function allowedHosts(): array {
        $raw = getenv(self::ENV_ALLOWED_HOSTS);
        if ($raw === false || trim($raw) === '') {
            return self::DEFAULT_HOSTS;
        }
        return array_values(array_filter(array_map('trim', explode(',', strtolower($raw)))));
    }

    public static function retentionHours(): int {
        $raw = getenv(self::ENV_RETENTION_HOURS);
        if ($raw === false || !is_numeric($raw) || (int) $raw <= 0) {
            return 24;
        }
        return (int) $raw;
    }

    /**
     * Gate every mutation. Returns an error envelope to return verbatim, or
     * null when the operation may proceed.
     */
    public static function guardMutation(SandboxAdapter $adapter, bool $confirm, string $operation): ?array {
        if ($confirm !== true) {
            return Envelope::error(
                'SANDBOX_CONFIRMATION_REQUIRED',
                "Operation '{$operation}' mutates a database and requires explicit approval.",
                "Re-run with confirm: true after reviewing the target reported by inspect_sandbox_state.",
                ['operation' => $operation]
            );
        }

        $environment = $adapter->detectEnvironment();
        $allowedEnvironments = self::allowedEnvironments();
        if (!in_array($environment, $allowedEnvironments, true)) {
            return Envelope::error(
                'SANDBOX_ENVIRONMENT_NOT_ALLOWLISTED',
                "Environment '{$environment}' is not allowlisted for sandbox mutations.",
                "Allowlist it via " . self::ENV_ALLOWLIST . " only if the target database is disposable.",
                ['environment' => $environment, 'allowed' => $allowedEnvironments]
            );
        }

        $db   = $adapter->getDbInfo();
        $host = strtolower((string) ($db['host'] ?? ''));
        $allowedHosts = self::allowedHosts();
        if (!in_array($host, $allowedHosts, true)) {
            return Envelope::error(
                'SANDBOX_REMOTE_TARGET_REJECTED',
                "Database host '{$host}' is not a local target.",
                "Sandbox mutations are restricted to local hosts. Override via " . self::ENV_ALLOWED_HOSTS . " only for a disposable instance.",
                ['host' => $host, 'allowed' => $allowedHosts]
            );
        }

        $liveDatabase = (string) ($db['database'] ?? '');
        if (self::looksProduction($liveDatabase)) {
            return Envelope::error(
                'SANDBOX_PRODUCTION_TARGET_REJECTED',
                "Database name '{$liveDatabase}' matches a production naming pattern.",
                "Point the sandbox at a disposable environment; production targets are rejected unconditionally.",
                ['database' => $liveDatabase]
            );
        }

        return null;
    }

    public static function looksProduction(string $database): bool {
        return (bool) preg_match('/(^|[_-])(prod|production|live|master|main)([_-]|$)/i', $database);
    }

    /**
     * Derive the isolated database name. Bounded to MySQL's 64-character
     * identifier limit and always carrying the sandbox marker.
     */
    public static function sandboxDatabaseName(string $liveDatabase, string $sandboxId): string {
        $base = preg_replace('/[^A-Za-z0-9_]/', '_', $liveDatabase) ?? 'drupal';
        $base = substr($base, 0, 40);
        return $base . self::MARKER . substr(sha1($sandboxId), 0, 8);
    }

    public static function fingerprint(string $sandboxId, string $database, string $host, string $port): string {
        return sha1(implode('|', [$sandboxId, $database, $host, $port]));
    }

    /**
     * Prove a restore/destroy target belongs to this service before touching it.
     *
     * Three independent conditions, because any one of them failing alone would
     * be enough to hit the site's real database.
     */
    public static function guardSandboxTarget(SandboxAdapter $adapter, array $meta, string $operation): ?array {
        $sandboxId = (string) ($meta['sandbox_id'] ?? '');
        $database  = (string) ($meta['database'] ?? '');
        $db        = $adapter->getDbInfo();
        $liveDatabase = (string) ($db['database'] ?? '');

        if ($database === '' || !str_contains($database, self::MARKER)) {
            return Envelope::error(
                'SANDBOX_TARGET_UNVERIFIED',
                "Recorded target '{$database}' does not carry the sandbox marker '" . self::MARKER . "'.",
                "Refusing to {$operation} a database this service did not create.",
                ['database' => $database, 'operation' => $operation]
            );
        }

        if (strcasecmp($database, $liveDatabase) === 0) {
            return Envelope::error(
                'SANDBOX_LIVE_TARGET_REJECTED',
                "Recorded target '{$database}' is the site's configured database.",
                "Refusing to {$operation} the live database under any confirmation.",
                ['database' => $database, 'live_database' => $liveDatabase]
            );
        }

        $expected = self::fingerprint(
            $sandboxId,
            $database,
            (string) ($db['host'] ?? ''),
            (string) ($db['port'] ?? '')
        );
        if (!hash_equals($expected, (string) ($meta['fingerprint'] ?? ''))) {
            return Envelope::error(
                'SANDBOX_FINGERPRINT_MISMATCH',
                "Sandbox '{$sandboxId}' was created against a different database target.",
                "The connection changed since the clone was created. Destroy and recreate the sandbox.",
                ['sandbox_id' => $sandboxId, 'database' => $database]
            );
        }

        return null;
    }
}
