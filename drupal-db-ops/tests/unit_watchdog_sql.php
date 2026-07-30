<?php

/**
 * Unit coverage for the SQL that debug_watchdog builds.
 *
 * Runs without a database: buildQuery() is called directly through reflection, so
 * the filter logic is asserted on its own. The value of that is specific — this
 * server exists for the case where Drupal will not boot, so its filters are used
 * exactly when nothing else can double-check them.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use DrupalMcp\DbOps\Adapter\PdoAdapter;
use DrupalMcp\DbOps\Tools\DebugWatchdog;
use DrupalMcp\DbOps\Support\Envelope;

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

/**
 * Call the private query builder with only the filters a test cares about.
 *
 * @return array{0: string, 1: array<string, mixed>}
 */
function build(array $filters = [], ?int $limit = 50): array {
    $defaults = [
        'wid' => null, 'severity' => null, 'type' => null,
        'query' => null, 'since' => null, 'until' => null, 'uid' => null,
    ];

    $method = new \ReflectionMethod(DebugWatchdog::class, 'buildQuery');
    $method->setAccessible(true);

    return $method->invoke(
        new DebugWatchdog(new PdoAdapter(__DIR__, __DIR__)),
        'watchdog',
        array_merge($defaults, $filters),
        $limit
    );
}

check('no filters produces no conditions', function() {
    [$sql, $params] = build();
    if ($params !== []) {
        fail('expected no bound parameters, got ' . json_encode($params));
    }
    if (strpos($sql, 'WHERE 1=1 ORDER BY') === false) {
        fail('expected an unfiltered WHERE clause, got: ' . $sql);
    }
});

check('severity 0 (Emergency) is bound as a condition', function() {
    // Regression guard for the Drush-side twin of this tool, which used
    // !empty($severity) and therefore silently dropped Emergency.
    [$sql, $params] = build(['severity' => '0']);
    if (!isset($params[':severity'])) {
        fail('severity 0 produced no bound parameter — the filter was dropped');
    }
    if ($params[':severity'] !== 0) {
        fail('expected integer 0, got ' . var_export($params[':severity'], true));
    }
    if (strpos($sql, 'AND severity = :severity') === false) {
        fail('severity condition missing from SQL: ' . $sql);
    }
});

check('severity is cast to an integer', function() {
    [, $params] = build(['severity' => '3']);
    if ($params[':severity'] !== 3) {
        fail('expected integer 3, got ' . var_export($params[':severity'], true));
    }
});

check('query matches both message and variables', function() {
    // Regression guard: `message` holds only the untranslated template, so
    // matching it alone misses the class names and paths in `variables`.
    [$sql, $params] = build(['query' => 'broken_module']);
    if (strpos($sql, '(message LIKE :query_message OR variables LIKE :query_variables)') === false) {
        fail('expected an OR over message and variables, got: ' . $sql);
    }
    if ($params[':query_message'] !== '%broken_module%' || $params[':query_variables'] !== '%broken_module%') {
        fail('expected both patterns bound to %broken_module%, got ' . json_encode($params));
    }
});

check('the two query placeholders are distinct', function() {
    // Reusing one named placeholder twice breaks under non-emulated prepares.
    [$sql] = build(['query' => 'x']);
    if (substr_count($sql, ':query_message') !== 1 || substr_count($sql, ':query_variables') !== 1) {
        fail('each placeholder must appear exactly once: ' . $sql);
    }
});

check('uid 0 (anonymous) is bound as a condition', function() {
    [, $params] = build(['uid' => 0]);
    if (!isset($params[':uid']) || $params[':uid'] !== 0) {
        fail('uid 0 produced no condition — anonymous-user queries would be unfiltered');
    }
});

check('relative time windows are converted to timestamps', function() {
    [$sql, $params] = build(['since' => '2026-01-01 00:00:00']);
    if (!isset($params[':since']) || !is_int($params[':since'])) {
        fail('expected an integer timestamp, got ' . var_export($params[':since'] ?? null, true));
    }
    if (strpos($sql, 'AND timestamp >= :since') === false) {
        fail('since condition missing from SQL: ' . $sql);
    }
});

check('an unparseable time window is skipped, not bound as false', function() {
    [$sql, $params] = build(['since' => 'not a date']);
    if (isset($params[':since'])) {
        fail('an unparseable date must not be bound, got ' . var_export($params[':since'], true));
    }
    if (strpos($sql, ':since') !== false) {
        fail('SQL references :since with nothing bound to it: ' . $sql);
    }
});

check('limit is clamped and never bound as a placeholder', function() {
    // MySQL rejects a placeholder in LIMIT under emulated prepares, so the value
    // is interpolated — which is only safe because it is clamped to an integer.
    [$sql, $params] = build([], 100000);
    if (strpos($sql, 'LIMIT 500') === false) {
        fail('expected the limit clamped to 500, got: ' . $sql);
    }
    foreach (array_keys($params) as $name) {
        if (str_contains($name, 'limit')) {
            fail('limit must not be a bound parameter');
        }
    }

    [$sqlLow] = build([], 0);
    if (strpos($sqlLow, 'LIMIT 1') === false) {
        fail('expected a zero limit clamped up to 1, got: ' . $sqlLow);
    }

    [$sqlNull] = build([], null);
    if (strpos($sqlNull, 'LIMIT 50') === false) {
        fail('expected the default limit of 50, got: ' . $sqlNull);
    }
});

check('the table name is taken from the caller, honouring a prefix', function() {
    $method = new \ReflectionMethod(DebugWatchdog::class, 'buildQuery');
    $method->setAccessible(true);
    [$sql] = $method->invoke(
        new DebugWatchdog(new PdoAdapter(__DIR__, __DIR__)),
        'myprefix_watchdog',
        ['wid' => null, 'severity' => null, 'type' => null, 'query' => null, 'since' => null, 'until' => null, 'uid' => null],
        50
    );
    if (strpos($sql, 'FROM myprefix_watchdog') === false) {
        fail('expected the prefixed table name in the query: ' . $sql);
    }
});

// --- missing-table detection -------------------------------------------------
// A missing `watchdog` table means dblog is not installed or logging goes to
// syslog/monolog. That must be reported as such, not as an empty log and not as
// an opaque internal error.

/**
 * PDOException carries SQLSTATE in the protected $code, which only reflection can set.
 */
function pdoException(string $message, string $sqlState = ''): \PDOException {
    $e = new \PDOException($message);
    if ($sqlState !== '') {
        $property = new \ReflectionProperty(\Exception::class, 'code');
        $property->setAccessible(true);
        $property->setValue($e, $sqlState);
    }
    return $e;
}

check('a MySQL missing-table error is recognised by message', function() {
    // Verbatim message from MySQL 8.0, confirmed against a live server.
    $e = pdoException("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'drupal.watchdog' doesn't exist");
    if (!Envelope::isMissingTable($e)) {
        fail('a MySQL missing-table message was not recognised');
    }
});

check('a missing-table error is recognised by SQLSTATE alone', function() {
    // Guards the code branch independently of message wording, which varies by
    // driver version and locale.
    foreach (['42S02', '42P01', '1146'] as $sqlState) {
        $e = pdoException('some driver-specific wording', $sqlState);
        if (!Envelope::isMissingTable($e)) {
            fail("SQLSTATE $sqlState was not recognised as a missing table");
        }
    }
});

check('a PostgreSQL missing-table error is recognised', function() {
    $e = new \PDOException('SQLSTATE[42P01]: Undefined table: 7 ERROR: relation "watchdog" does not exist');
    if (!Envelope::isMissingTable($e)) {
        fail('a 42P01 missing-table error was not recognised');
    }
});

check('a missing-column error is NOT treated as a missing table', function() {
    // MySQL 42S22 — verified against a live server. Misclassifying this would
    // hide a real schema fault behind "dblog is not installed".
    $mysql = new \PDOException("SQLSTATE[42S22]: Column not found: 1054 Unknown column 'nope' in 'field list'");
    if (Envelope::isMissingTable($mysql)) {
        fail('a missing-column error was misclassified as a missing table');
    }

    // PostgreSQL phrases a missing column with the same "does not exist" wording
    // a naive substring check would match.
    $pgsql = new \PDOException('SQLSTATE[42703]: Undefined column: 7 ERROR: column "nope" does not exist');
    if (Envelope::isMissingTable($pgsql)) {
        fail('a PostgreSQL missing-column error was misclassified as a missing table');
    }
});

check('a connection failure is NOT treated as a missing table', function() {
    $e = new \PDOException('SQLSTATE[HY000] [2002] Connection refused');
    if (Envelope::isMissingTable($e)) {
        fail('a connection failure was misclassified as a missing table');
    }
});

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
