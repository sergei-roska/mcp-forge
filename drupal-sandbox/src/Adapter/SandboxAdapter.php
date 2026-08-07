<?php

namespace DrupalMcp\Sandbox\Adapter;

use DrupalMcp\SharedArgs\LazyProjectRoots;
use Symfony\Component\Process\Process;

/**
 * Environment adapter for the sandbox server.
 *
 * Provides three capabilities the sandbox tools need and that no other server
 * exposes together:
 *   - Drush execution through the project's environment wrapper (dumps).
 *   - Drupal database credentials, with the container port forwarding resolved
 *     so the MCP host process can reach the database directly.
 *   - PDO connections that can target a database OTHER than the site's own,
 *     which is the whole point of an isolated clone. Drush cannot do this:
 *     every drush sql:* command targets the configured connection.
 */
class SandboxAdapter {
    use LazyProjectRoots;

    private ?string $environment = null;
    private ?array $dbInfo = null;

    public function __construct(?string $projectRoot = null, ?string $drupalRoot = null, ?array $argv = null, ?string $entryPoint = null) {
        $this->initLazyRoots($projectRoot, $drupalRoot, $argv, $entryPoint);
    }

    private function rootResolutionException(string $message): \Exception {
        return new AdapterException($message);
    }

    public function detectEnvironment(): string {
        $this->ensureResolved();

        if ($this->environment !== null) {
            return $this->environment;
        }

        if (file_exists($this->projectRoot . '/.lando.yml')) {
            $process = new Process(['lando', 'version'], $this->projectRoot);
            $process->setTimeout(30.0);
            $process->run();
            if ($process->isSuccessful()) {
                $this->environment = 'lando';
                return 'lando';
            }
        }

        if (is_dir($this->projectRoot . '/.ddev')) {
            $process = new Process(['ddev', '--version'], $this->projectRoot);
            $process->setTimeout(30.0);
            $process->run();
            if ($process->isSuccessful()) {
                $this->environment = 'ddev';
                return 'ddev';
            }
        }

        $this->environment = 'local';
        return 'local';
    }

    public function runDrush(array $args, float $timeout = 600.0): Process {
        $this->ensureResolved();
        $env = $this->detectEnvironment();

        if ($env === 'lando') {
            $cmd = array_merge(['lando', 'drush'], $args);
        } elseif ($env === 'ddev') {
            $cmd = array_merge(['ddev', 'drush'], $args);
        } else {
            $vendorDrush = $this->projectRoot . '/vendor/bin/drush';
            $cmd = array_merge([file_exists($vendorDrush) ? $vendorDrush : 'drush'], $args);
        }

        $process = new Process($cmd, $this->projectRoot);
        $process->setTimeout($timeout);
        $process->run();

        return $process;
    }

    /**
     * Translate a host path into the path the same file has inside the
     * container. Drush runs in the container, so a host-absolute --result-file
     * would point at a directory that does not exist there.
     */
    public function containerPath(string $hostPath): string {
        $this->ensureResolved();
        $root = rtrim($this->projectRoot, '/');

        if (strpos($hostPath, $root) !== 0) {
            return $hostPath;
        }
        $relative = ltrim(substr($hostPath, strlen($root)), '/');

        switch ($this->detectEnvironment()) {
            case 'lando':
                return '/app/' . $relative;
            case 'ddev':
                return '/var/www/html/' . $relative;
            default:
                return $hostPath;
        }
    }

    /**
     * Database credentials from settings.php, with the container's forwarded
     * port substituted so a host-side PDO connection can reach the service.
     */
    public function getDbInfo(): array {
        $this->ensureResolved();
        if ($this->dbInfo !== null) {
            return $this->dbInfo;
        }

        $settingsFile = $this->drupalRoot . '/sites/default/settings.php';
        if (!file_exists($settingsFile)) {
            throw new AdapterException("settings.php not found at: {$settingsFile}");
        }

        // Stubs so an include of settings.php survives undefined variables.
        $app_root  = $this->drupalRoot;
        $site_path = 'sites/default';
        $databases = [];
        $settings  = [];
        $config    = [];
        $config_directories = [];

        // Output during the include must never reach stdout: that is the MCP
        // protocol stream. Discard it in finally, exactly once.
        ob_start();
        try {
            // phpcs:ignore
            include $settingsFile;
        } catch (\Throwable $e) {
            // A broken settings.php still yields credentials set before the failure.
        } finally {
            ob_end_clean();
        }

        if (empty($databases)) {
            throw new AdapterException("No \$databases found in settings.php.");
        }

        $db = $databases['default']['default'] ?? reset($databases['default'] ?? [reset($databases)]);
        if (!is_array($db) || empty($db['driver'])) {
            throw new AdapterException("Could not parse database connection info from settings.php.");
        }

        $this->dbInfo = $this->resolveDynamicPort($db);
        return $this->dbInfo;
    }

    private function resolveDynamicPort(array $db): array {
        $host = $db['host'] ?? '127.0.0.1';
        if ($host === '127.0.0.1' || $host === 'localhost') {
            return $db;
        }

        $env = $this->detectEnvironment();

        if ($env === 'lando') {
            $process = new Process(['lando', 'info', '--format', 'json'], $this->projectRoot);
            $process->setTimeout(60.0);
            $process->run();
            if ($process->isSuccessful()) {
                $info = json_decode($process->getOutput(), true);
                if (is_array($info)) {
                    foreach ($info as $service) {
                        $isDb = ($service['service'] ?? '') === 'database'
                            || ($service['internal_connection']['host'] ?? '') === $host;
                        if (!$isDb) {
                            continue;
                        }
                        $ext = $service['external_connection'] ?? [];
                        if (isset($ext['host'], $ext['port']) && $ext['port'] !== 'not forwarded') {
                            $db['host'] = $ext['host'] === '0.0.0.0' ? '127.0.0.1' : $ext['host'];
                            $db['port'] = $ext['port'];
                        }
                        break;
                    }
                }
            }
        } elseif ($env === 'ddev') {
            $process = new Process(['ddev', 'describe', '-j'], $this->projectRoot);
            $process->setTimeout(60.0);
            $process->run();
            if ($process->isSuccessful()) {
                $info = json_decode($process->getOutput(), true);
                if (is_array($info) && isset($info['raw']['dbinfo']['published_port'])) {
                    $db['host'] = '127.0.0.1';
                    $db['port'] = $info['raw']['dbinfo']['published_port'];
                }
            }
        }

        return $db;
    }

    /**
     * Connect to a specific database, or to the server itself when $database is
     * null (required for CREATE/DROP DATABASE, which have no schema context).
     */
    public function pdo(?string $database = null): \PDO {
        $db = $this->getDbInfo();

        $driver = strtolower($db['driver'] ?? 'mysql');
        if (!in_array($driver, ['mysql', 'mysqli', 'mariadb'], true)) {
            throw new AdapterException(
                "Sandbox isolation supports MySQL/MariaDB only; settings.php declares driver '{$driver}'."
            );
        }

        $host = $db['host'] ?? '127.0.0.1';
        $port = $db['port'] ?? 3306;

        $dsn = "mysql:host={$host};port={$port};charset=utf8mb4";
        if ($database !== null) {
            self::assertIdentifier($database);
            $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
        }

        try {
            return new \PDO($dsn, $db['username'] ?? '', $db['password'] ?? '', [
                \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
        } catch (\PDOException $e) {
            throw new AdapterException("PDO connection failed: " . $e->getMessage());
        }
    }

    /**
     * Database identifiers cannot be bound as parameters, so every name that
     * reaches a DDL string passes through here first.
     */
    public static function assertIdentifier(string $name): void {
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            throw new AdapterException("Refusing unsafe database identifier: {$name}");
        }
    }

    public function databaseExists(string $database): bool {
        self::assertIdentifier($database);
        $pdo = $this->pdo();
        $stmt = $pdo->prepare(
            'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = :name'
        );
        $stmt->execute(['name' => $database]);
        return $stmt->fetchColumn() !== false;
    }
}
