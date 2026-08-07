<?php

namespace DrupalMcp\Sandbox\Support;

use DrupalMcp\Sandbox\Adapter\SandboxAdapter;

/**
 * The DDL and data-movement primitives behind clone/restore/destroy.
 *
 * Cloning copies server-side (CREATE TABLE ... LIKE + INSERT ... SELECT) rather
 * than dumping to a file and reading it back: it never materialises the site's
 * data on disk, and it cannot be redirected by the contents of a dump.
 */
class DatabaseOperator {

    /**
     * Statements that would move writes out of the target schema. A dump taken
     * with --databases carries `USE \`live\`;`, which would silently redirect
     * an import into the site's own database and defeat every guard upstream.
     */
    private const REDIRECT_PATTERN = '/^\s*(USE|CREATE\s+DATABASE|CREATE\s+SCHEMA|DROP\s+DATABASE|DROP\s+SCHEMA|ALTER\s+DATABASE)\b/i';

    private SandboxAdapter $adapter;

    public function __construct(SandboxAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function createDatabase(string $database): void {
        SandboxAdapter::assertIdentifier($database);
        $this->adapter->pdo()->exec(
            "CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
        );
    }

    public function dropDatabase(string $database): void {
        SandboxAdapter::assertIdentifier($database);
        $this->adapter->pdo()->exec("DROP DATABASE IF EXISTS `{$database}`");
    }

    /**
     * Copy every base table from one schema into another.
     *
     * @return array{tables:int,views_skipped:int}
     */
    public function copyTables(string $from, string $to): array {
        SandboxAdapter::assertIdentifier($from);
        SandboxAdapter::assertIdentifier($to);

        $pdo = $this->adapter->pdo();

        $stmt = $pdo->prepare(
            'SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = :db ORDER BY TABLE_NAME'
        );
        $stmt->execute(['db' => $from]);
        $rows = $stmt->fetchAll();

        $tables = 0;
        $viewsSkipped = 0;

        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($rows as $row) {
                $name = (string) ($row['TABLE_NAME'] ?? '');
                $type = (string) ($row['TABLE_TYPE'] ?? '');

                if ($name === '') {
                    continue;
                }
                if (strcasecmp($type, 'BASE TABLE') !== 0) {
                    $viewsSkipped++;
                    continue;
                }

                SandboxAdapter::assertIdentifier($name);
                $pdo->exec("CREATE TABLE `{$to}`.`{$name}` LIKE `{$from}`.`{$name}`");
                $pdo->exec("INSERT INTO `{$to}`.`{$name}` SELECT * FROM `{$from}`.`{$name}`");
                $tables++;
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        return ['tables' => $tables, 'views_skipped' => $viewsSkipped];
    }

    /**
     * Execute a dump file against one specific database.
     *
     * @return array{statements:int,skipped_redirects:int}
     */
    public function importScript(string $database, string $path): array {
        SandboxAdapter::assertIdentifier($database);

        if (SqlScript::hasUnsupportedDelimiter($path)) {
            throw new \RuntimeException(
                'Dump contains a DELIMITER directive (stored routines); this importer cannot segment it safely.'
            );
        }

        $pdo = $this->adapter->pdo($database);
        $executed = 0;
        $skipped  = 0;

        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach (SqlScript::statements($path) as $statement) {
                if (preg_match(self::REDIRECT_PATTERN, $statement)) {
                    $skipped++;
                    continue;
                }
                $pdo->exec($statement);
                $executed++;
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        return ['statements' => $executed, 'skipped_redirects' => $skipped];
    }

    /** Empty a sandbox schema without dropping it. */
    public function truncateDatabase(string $database): void {
        $this->dropDatabase($database);
        $this->createDatabase($database);
    }
}
