<?php

/**
 * Unit coverage for PdoAdapter credential resolution.
 *
 * This is the code the whole server rests on: settings.php on disk says the database
 * lives at host `database`, which is only reachable from inside the container, so
 * without resolveDynamicPort() rewriting it to the forwarded host port, PDO cannot
 * connect at all and every tool fails. It ran uncommitted and untested.
 *
 * No database is contacted here — only credential parsing and port rewriting.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use DrupalMcp\DbOps\Adapter\PdoAdapter;

$fixtures = __DIR__ . '/fixtures';

// Put the mock lando ahead of any real one.
putenv('PATH=' . $fixtures . '/bin:' . getenv('PATH'));
$_ENV['PATH'] = getenv('PATH');
$_SERVER['PATH'] = getenv('PATH');

$passed = 0;
$failed = 0;

function check(string $name, callable $test): void {
    global $passed, $failed;
    echo "Running test '$name'... ";
    try {
        $test();
        echo "PASSED\n";
        $passed++;
    } catch (\Throwable $e) {
        echo "FAILED\n  " . $e->getMessage() . "\n";
        $failed++;
    }
}

function fail(string $message): void {
    throw new \Exception($message);
}

function setCase(?string $case): void {
    if ($case === null) {
        putenv('MOCK_LANDO_CASE');
        unset($_ENV['MOCK_LANDO_CASE'], $_SERVER['MOCK_LANDO_CASE']);
        return;
    }
    putenv("MOCK_LANDO_CASE=$case");
    $_ENV['MOCK_LANDO_CASE'] = $case;
    $_SERVER['MOCK_LANDO_CASE'] = $case;
}

function dbInfo(string $case): array {
    global $fixtures;
    setCase($case);
    // A fresh adapter each time: credentials and the environment are cached.
    return (new PdoAdapter($fixtures, $fixtures . '/web'))->getDbInfo();
}

check('credentials are parsed from settings.php', function() {
    $info = dbInfo('forwarded');
    foreach (['driver' => 'mysql', 'database' => 'drupal', 'username' => 'drupal'] as $key => $expected) {
        if (($info[$key] ?? null) !== $expected) {
            fail("expected $key=$expected, got " . var_export($info[$key] ?? null, true));
        }
    }
});

check('a settings.php that includes a missing file still yields credentials', function() {
    // The fixture includes a non-existent settings.local.php on purpose: real
    // projects do this, and a crashed site is exactly when it must not break.
    $info = dbInfo('forwarded');
    if (empty($info['driver'])) {
        fail('credentials were lost when settings.php included a missing file');
    }
});

check('the in-container host is rewritten to the forwarded host port', function() {
    // Without this the server cannot reach the database at all.
    $info = dbInfo('forwarded');
    if ($info['host'] !== '127.0.0.1') {
        fail("expected host 127.0.0.1, got " . var_export($info['host'], true));
    }
    if ((string) $info['port'] !== '32773') {
        fail("expected the forwarded port 32773, got " . var_export($info['port'], true));
    }
});

check('a 0.0.0.0 bind address is normalised to 127.0.0.1', function() {
    // PDO cannot connect to a wildcard address.
    $info = dbInfo('wildcard');
    if ($info['host'] !== '127.0.0.1') {
        fail("expected 0.0.0.0 to become 127.0.0.1, got " . var_export($info['host'], true));
    }
    if ((string) $info['port'] !== '32773') {
        fail("expected the forwarded port to still be applied, got " . var_export($info['port'], true));
    }
});

check('an unforwarded port leaves settings.php untouched', function() {
    // Rewriting to a literal "not forwarded" port would produce a confusing error.
    $info = dbInfo('not_forwarded');
    if ($info['host'] !== 'database' || (string) $info['port'] !== '3306') {
        fail('expected the original host/port to be preserved, got ' . json_encode([$info['host'], $info['port']]));
    }
});

check('a missing database service leaves settings.php untouched', function() {
    $info = dbInfo('absent');
    if ($info['host'] !== 'database') {
        fail('expected the original host to be preserved, got ' . var_export($info['host'], true));
    }
});

check('an already-local host skips environment detection entirely', function() {
    // Guards the early return: no shell-out should be needed, so the result must
    // hold even with the mock configured to report an unusable database.
    global $fixtures;
    $localSettings = $fixtures . '/web-local/sites/default/settings.php';
    if (!file_exists($localSettings)) {
        fail("fixture missing: $localSettings");
    }
    setCase('absent');
    $info = (new PdoAdapter($fixtures, $fixtures . '/web-local'))->getDbInfo();
    if ($info['host'] !== '127.0.0.1' || (string) $info['port'] !== '3306') {
        fail('a local host must be left alone, got ' . json_encode([$info['host'], $info['port']]));
    }
});

check('a missing settings.php fails with a clear message', function() {
    global $fixtures;
    try {
        (new PdoAdapter($fixtures, $fixtures))->getDbInfo();
        fail('expected an exception for a missing settings.php');
    } catch (\Throwable $e) {
        if (!str_contains($e->getMessage(), 'settings.php not found')) {
            fail('expected a "settings.php not found" message, got: ' . $e->getMessage());
        }
    }
});

setCase(null);

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
