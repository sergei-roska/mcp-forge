<?php

/**
 * Smoke tests for drupal-sandbox.
 *
 * Covers the logic that decides whether a destructive operation is allowed and
 * how a dump is segmented. Both are safety-critical and neither needs a
 * database, so these run without composer install or a live environment.
 *
 * Run: php tests/run_smoke_tests.php
 */

require_once __DIR__ . '/../src/Support/SqlScript.php';
require_once __DIR__ . '/../src/Support/Envelope.php';
require_once __DIR__ . '/../src/Support/SandboxPolicy.php';
require_once __DIR__ . '/../src/Support/SandboxRegistry.php';
require_once __DIR__ . '/../src/Support/DatabaseOperator.php';

use DrupalMcp\Sandbox\Support\DatabaseOperator;
use DrupalMcp\Sandbox\Support\SandboxPolicy;
use DrupalMcp\Sandbox\Support\SandboxRegistry;
use DrupalMcp\Sandbox\Support\SqlScript;

$passed = 0;
$failed = 0;

function check(string $name, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  PASS  {$name}\n";
    } else {
        $failed++;
        echo "  FAIL  {$name}" . ($detail !== '' ? " -- {$detail}" : '') . "\n";
    }
}

function parse(string $sql): array {
    $path = tempnam(sys_get_temp_dir(), 'sbtest_');
    file_put_contents($path, $sql);
    try {
        return iterator_to_array(SqlScript::statements($path), false);
    } finally {
        @unlink($path);
    }
}

echo "\n== SqlScript: statement segmentation ==\n";

$stmts = parse("INSERT INTO t VALUES ('a;b');\n");
check('semicolon inside a string literal does not split', count($stmts) === 1, 'got ' . count($stmts));
check('string literal content preserved', isset($stmts[0]) && str_contains($stmts[0], 'a;b'));

$stmts = parse("INSERT INTO t VALUES ('it\\'s;x');\nSELECT 1;\n");
check('backslash-escaped quote does not end the string', count($stmts) === 2, 'got ' . count($stmts));

$stmts = parse("-- comment; with semicolon\nSELECT 1;\n");
check('line comment is dropped', count($stmts) === 1 && trim($stmts[0]) === 'SELECT 1', json_encode($stmts));

$stmts = parse("SELECT 1-- trailing\nFROM t;\n");
check('trailing line comment keeps tokens separated', count($stmts) === 1 && str_contains($stmts[0], "1\nFROM"), json_encode($stmts));

$stmts = parse("SELECT 5--3;\n");
check('`--` without following space stays arithmetic', count($stmts) === 1 && str_contains($stmts[0], '5--3'), json_encode($stmts));

$stmts = parse("/* multi;line\n comment */ SELECT 2;\n");
check('block comment with semicolon does not split', count($stmts) === 1, 'got ' . count($stmts));

$stmts = parse("/*!40101 SET NAMES utf8 */;\n");
check('MySQL conditional comment is kept executable', count($stmts) === 1 && str_contains($stmts[0], '40101'), json_encode($stmts));

$stmts = parse("CREATE TABLE `we;ird` (a int);\n");
check('semicolon inside backtick identifier does not split', count($stmts) === 1, 'got ' . count($stmts));

$stmts = parse("SELECT \"a;b\";\n");
check('semicolon inside double-quoted string does not split', count($stmts) === 1, 'got ' . count($stmts));

$stmts = parse("SELECT 1;\nSELECT 2;\nSELECT 3");
check('trailing statement without semicolon is yielded', count($stmts) === 3, 'got ' . count($stmts));

$path = tempnam(sys_get_temp_dir(), 'sbtest_');
file_put_contents($path, "DELIMITER $$\nCREATE PROCEDURE p() BEGIN SELECT 1; END$$\n");
check('DELIMITER directive is detected as unsupported', SqlScript::hasUnsupportedDelimiter($path));
@unlink($path);

$path = tempnam(sys_get_temp_dir(), 'sbtest_');
file_put_contents($path, "SELECT 1;\n");
check('ordinary dump is not flagged as DELIMITER', !SqlScript::hasUnsupportedDelimiter($path));
@unlink($path);

echo "\n== DatabaseOperator: schema-redirect protection ==\n";

// A dump taken with --databases carries `USE `live`;`. If that reached the
// server, the import would land in the site database despite every guard.
$ref = new ReflectionClass(DatabaseOperator::class);
$pattern = $ref->getConstant('REDIRECT_PATTERN');

$mustSkip = [
    'USE `live_db`',
    'use live_db',
    'CREATE DATABASE `x`',
    'CREATE SCHEMA x',
    'DROP DATABASE x',
    'DROP SCHEMA x',
    'ALTER DATABASE x CHARACTER SET utf8',
    "  \n USE `live_db`",
];
foreach ($mustSkip as $sql) {
    check('redirect blocked: ' . trim(str_replace("\n", ' ', $sql)), (bool) preg_match($pattern, $sql));
}

$mustPass = [
    'INSERT INTO users VALUES (1)',
    'CREATE TABLE node (nid int)',
    "INSERT INTO t VALUES ('USE `live_db`')",
    'SELECT * FROM watchdog',
];
foreach ($mustPass as $sql) {
    check('data statement allowed: ' . substr($sql, 0, 34), !preg_match($pattern, $sql));
}

echo "\n== SandboxPolicy: naming and fingerprinting ==\n";

$name = SandboxPolicy::sandboxDatabaseName('drupal10', 'sandbox_abc123');
check('sandbox name carries the marker', str_contains($name, SandboxPolicy::MARKER), $name);
check('sandbox name differs from the live name', $name !== 'drupal10');
check('sandbox name is a legal MySQL identifier', (bool) preg_match('/^[A-Za-z0-9_]{1,64}$/', $name), $name);

$long = SandboxPolicy::sandboxDatabaseName(str_repeat('averylongdatabasename', 5), 'sandbox_x');
check('sandbox name respects the 64-char identifier limit', strlen($long) <= 64, 'len=' . strlen($long));

$unsafe = SandboxPolicy::sandboxDatabaseName('bad-name;DROP', 'sandbox_y');
check('unsafe characters are neutralised', (bool) preg_match('/^[A-Za-z0-9_]+$/', $unsafe), $unsafe);

$fp1 = SandboxPolicy::fingerprint('sandbox_1', 'db_sb_aaaa', '127.0.0.1', '3306');
$fp2 = SandboxPolicy::fingerprint('sandbox_1', 'db_sb_aaaa', '127.0.0.1', '3306');
$fp3 = SandboxPolicy::fingerprint('sandbox_1', 'db_sb_aaaa', '127.0.0.1', '3307');
check('fingerprint is stable for identical input', $fp1 === $fp2);
check('fingerprint changes when the port changes', $fp1 !== $fp3);

echo "\n== SandboxPolicy: production detection ==\n";

foreach (['prod', 'my_prod', 'site_production', 'drupal_live', 'main', 'db-master'] as $dbName) {
    check("rejects production-looking name: {$dbName}", SandboxPolicy::looksProduction($dbName));
}
foreach (['drupal10', 'lando_db', 'test_site', 'dev_db'] as $dbName) {
    check("allows disposable-looking name: {$dbName}", !SandboxPolicy::looksProduction($dbName));
}

echo "\n== SandboxPolicy: environment allowlist defaults ==\n";

$envs = SandboxPolicy::allowedEnvironments();
check('lando is allowlisted by default', in_array('lando', $envs, true));
check('ddev is allowlisted by default', in_array('ddev', $envs, true));
check('bare local is NOT allowlisted by default', !in_array('local', $envs, true), implode(',', $envs));

echo "\n== SandboxRegistry: retention ==\n";

$created = date('c', time() - 3600);
$expires = SandboxRegistry::expiresAt($created, 24);
check('expiry is placed after creation', strtotime($expires) > strtotime($created));
check('a fresh record is not expired', !SandboxRegistry::isExpired($expires));
check('a past deadline is expired', SandboxRegistry::isExpired(date('c', time() - 60)));

echo "\n----------------------------------------\n";
echo "passed: {$passed}   failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
