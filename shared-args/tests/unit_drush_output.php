<?php

/**
 * Unit coverage for DrushOutput::extractJson().
 *
 * The case that matters was found by probing a real Lando project with the appserver
 * container stopped: `lando drush` ran the command successfully in a one-off
 * container, then appended "Going to remove <container>" to stdout. Decoding the
 * whole stream failed, and every Drush-backed tool reported DRUPAL_BOOTSTRAP_FAILED
 * for a call that had actually succeeded.
 */

// shared-args is a path dependency with no vendor dir of its own.
require_once __DIR__ . '/../../drupal-ops/vendor/autoload.php';

use DrupalMcp\SharedArgs\DrushOutput;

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

function assertDecodesTo(string $output, $expected, string $context): void {
    $payload = DrushOutput::extractJson($output);
    if ($payload === null) {
        fail("$context: no JSON extracted from " . var_export($output, true));
    }
    $actual = json_decode($payload, true);
    if ($actual !== $expected) {
        fail("$context: expected " . json_encode($expected) . ', got ' . json_encode($actual));
    }
}

check('clean JSON passes through untouched', function() {
    assertDecodesTo('{"items":[1,2,3]}', ['items' => [1, 2, 3]], 'clean object');
    assertDecodesTo('[1,2,3]', [1, 2, 3], 'clean array');
});

check('the lando container-removal line is stripped', function() {
    // Verbatim stdout captured from a live probe with the appserver stopped.
    $output = "{\"probe\":\"ok\"}\nGoing to remove busapsp_appserver_1\n";
    assertDecodesTo($output, ['probe' => 'ok'], 'trailing lando notice');
});

check('a realistic tool payload survives trailing noise', function() {
    $payload = json_encode(['items' => [
        ['route_name' => '<front>', 'path' => '/', 'controller' => 'unknown'],
        ['route_name' => 'system.admin', 'path' => '/admin', 'controller' => 'unknown'],
    ]]);
    $decoded = json_decode($payload, true);
    assertDecodesTo($payload . "\nGoing to remove busapsp_appserver_1\n", $decoded, 'route payload');
});

check('leading noise is stripped', function() {
    $output = "Container busapsp_appserver_1  Started\n{\"probe\":\"ok\"}";
    assertDecodesTo($output, ['probe' => 'ok'], 'leading notice');
});

check('noise on both sides is stripped', function() {
    $output = "Container Started\n{\"probe\":\"ok\"}\nGoing to remove busapsp_appserver_1";
    assertDecodesTo($output, ['probe' => 'ok'], 'surrounded');
});

check('a pretty-printed payload is recovered by bracket span', function() {
    $output = "noise before\n" . json_encode(['a' => ['b' => 1]], JSON_PRETTY_PRINT) . "\nnoise after";
    assertDecodesTo($output, ['a' => ['b' => 1]], 'pretty printed');
});

check('the longest candidate wins over a fragment of itself', function() {
    // A nested object printed on its own line must not shadow the real payload.
    $output = "{\"a\":1}\n{\"items\":[{\"a\":1},{\"b\":2}],\"total\":2}";
    assertDecodesTo($output, ['items' => [['a' => 1], ['b' => 2]], 'total' => 2], 'longest wins');
});

check('an error payload from the wrapper is preserved', function() {
    // The adapters inspect $result['error'] to distinguish bootstrap failures, so
    // this shape must survive extraction intact.
    $output = '{"error":"DRUPAL_NOT_BOOTSTRAPPED","message":"boom"}' . "\nGoing to remove x";
    assertDecodesTo($output, ['error' => 'DRUPAL_NOT_BOOTSTRAPPED', 'message' => 'boom'], 'error payload');
});

check('output with no JSON at all returns null', function() {
    foreach (['', '   ', "Error response from daemon: container is not running\n"] as $output) {
        if (DrushOutput::extractJson($output) !== null) {
            fail('expected null for non-JSON output: ' . var_export($output, true));
        }
    }
});

check('truncated JSON is not silently accepted', function() {
    // A genuinely cut-off payload must still fail, rather than decode partially.
    if (DrushOutput::extractJson('{"items":[1,2,3') !== null) {
        fail('truncated JSON must not be treated as valid');
    }
});

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
