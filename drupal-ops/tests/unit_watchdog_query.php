<?php

/**
 * Unit coverage for the watchdog query that debug_watchdog generates.
 *
 * The smoke tests in run_smoke_tests.php pattern-match the generated PHP as a
 * string and return canned rows, so they cannot see which conditions the snippet
 * actually applies. That blind spot is how two filter bugs survived: severity 0
 * was silently dropped, and a declared request_id filter was never applied at all.
 *
 * This test executes the generated snippet against a recording stub of Drupal's
 * query builder and asserts on the conditions that come out.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use DrupalMcp\Ops\Adapter\DrushAdapter;
use DrupalMcp\Ops\Tools\DebugWatchdog;

/**
 * Records every condition applied to a select query.
 */
class QueryRecorder {
    public array $conditions = [];
    public array $fields = [];
    public ?array $range = null;
    public array $orderBy = [];
    private array $rows;

    public function __construct(array $rows = []) {
        $this->rows = $rows;
    }

    public function fields($alias, array $fields) {
        $this->fields = $fields;
        return $this;
    }

    /**
     * Mirrors Drupal's signature: either (field, value, operator) or (conditionGroup).
     */
    public function condition($field, $value = null, $operator = '=') {
        if ($field instanceof self) {
            $this->conditions[] = ['or' => $field->conditions];
            return $this;
        }
        $this->conditions[] = ['field' => $field, 'value' => $value, 'operator' => $operator];
        return $this;
    }

    public function orConditionGroup() {
        return new self();
    }

    public function orderBy($field, $direction = 'ASC') {
        $this->orderBy[] = [$field, $direction];
        return $this;
    }

    public function range($start, $length) {
        $this->range = [$start, $length];
        return $this;
    }

    public function execute() {
        return new \ArrayIterator($this->rows);
    }
}

class MockDatabase {
    public static ?QueryRecorder $lastQuery = null;
    public static array $rows = [];

    public function select($table, $alias) {
        self::$lastQuery = new QueryRecorder(self::$rows);
        return self::$lastQuery;
    }

    public function escapeLike($string) {
        return addcslashes($string, '\%_');
    }
}

class Drupal {
    public static function database() {
        return new MockDatabase();
    }
}

/**
 * Executes the generated snippet instead of pattern-matching it.
 */
class EvaluatingDrushAdapter extends DrushAdapter {
    public function __construct() {
        // Deliberately skips the parent constructor: no roots to resolve here.
    }

    public function getProjectRoot(): string {
        return '/mock/project/root';
    }

    public function getDrupalRoot(): string {
        return '/mock/project/root/web';
    }

    public function evaluate(string $phpCode, array $params = []): array {
        $result = eval($phpCode);
        return is_array($result) ? $result : [];
    }
}

MockDatabase::$rows = [
    (object) [
        'wid'       => 1001,
        'uid'       => 0,
        'type'      => 'php',
        'message'   => '%type: @message in %function (line %line of %file).',
        'variables' => serialize([
            '%type'     => 'Error',
            '@message'  => 'Class "Drupal\\broken_module\\Widget" not found',
            '%function' => 'broken_module_page()',
            '%line'     => 42,
            '%file'     => '/var/www/web/modules/custom/broken_module/broken_module.module',
        ]),
        'severity'  => 0,
        'timestamp' => 1750000000,
    ],
];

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
 * Returns the first recorded condition for a column, or null.
 */
function conditionFor(string $field): ?array {
    foreach (MockDatabase::$lastQuery->conditions as $c) {
        if (($c['field'] ?? null) === $field) {
            return $c;
        }
    }
    return null;
}

function orGroup(): ?array {
    foreach (MockDatabase::$lastQuery->conditions as $c) {
        if (isset($c['or'])) {
            return $c['or'];
        }
    }
    return null;
}

$adapter = new EvaluatingDrushAdapter();
$tool = new DebugWatchdog($adapter);

check('severity 0 (Emergency) is applied as a condition', function() use ($tool) {
    // Regression guard: the snippet used !empty($params['severity']), and
    // empty("0") is true, so Emergency-only queries came back unfiltered.
    $tool->execute(severity: '0');
    $c = conditionFor('severity');
    if ($c === null) {
        fail('severity 0 produced no condition — the filter was silently dropped');
    }
    if ($c['value'] !== 0) {
        fail('expected severity condition value 0, got ' . var_export($c['value'], true));
    }
});

check('severity 3 (Error) is applied as a condition', function() use ($tool) {
    $tool->execute(severity: '3');
    $c = conditionFor('severity');
    if ($c === null || $c['value'] !== 3) {
        fail('expected severity condition value 3, got ' . var_export($c, true));
    }
});

check('no severity argument leaves severity unfiltered', function() use ($tool) {
    $tool->execute();
    if (conditionFor('severity') !== null) {
        fail('severity was filtered even though no severity argument was given');
    }
});

check('query matches the message template and the variables column', function() use ($tool) {
    // Regression guard: matching only `message` misses the real error text,
    // which lives in the serialized `variables` column.
    $tool->execute(query: 'broken_module');
    $group = orGroup();
    if ($group === null) {
        fail('expected an OR condition group for the query filter, none recorded');
    }
    $columns = array_column($group, 'field');
    sort($columns);
    if ($columns !== ['message', 'variables']) {
        fail('expected OR over [message, variables], got ' . json_encode($columns));
    }
    // The underscore is a LIKE wildcard, so escapeLike() must escape it.
    $expected = '%broken\\_module%';
    foreach ($group as $c) {
        if ($c['operator'] !== 'LIKE') {
            fail('expected LIKE operator, got ' . var_export($c['operator'], true));
        }
        if ($c['value'] !== $expected) {
            fail('expected ' . var_export($expected, true) . ' pattern, got ' . var_export($c['value'], true));
        }
    }
});

check('uid 0 (anonymous) is applied as a condition', function() use ($tool) {
    $tool->execute(uid: 0);
    if (conditionFor('uid') === null) {
        fail('uid 0 produced no condition — anonymous-user queries would be unfiltered');
    }
});

check('debug_watchdog declares no request_id parameter', function() {
    // Core's watchdog schema has no request_id column (checked against Drupal
    // 10.6), so the parameter could never be honoured. It must stay absent
    // rather than return unfiltered results under a filtering name.
    $params = array_map(
        fn(\ReflectionParameter $p) => $p->getName(),
        (new \ReflectionMethod(DebugWatchdog::class, 'execute'))->getParameters()
    );
    if (in_array('request_id', $params, true)) {
        fail('request_id is declared again but the watchdog table has no such column');
    }
});

check('message template is interpolated from variables', function() use ($tool) {
    $res = $tool->execute();
    $message = $res['data'][0]['message'] ?? '';
    if (strpos($message, 'Class "Drupal\\broken_module\\Widget" not found') === false) {
        fail('expected the variables to be interpolated into the message, got: ' . $message);
    }
    if (strpos($message, '@message') !== false) {
        fail('placeholder left uninterpolated in: ' . $message);
    }
});

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
