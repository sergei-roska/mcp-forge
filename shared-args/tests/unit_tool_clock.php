<?php

/**
 * Unit coverage for ToolClock, which backs meta.elapsed_ms in all seven servers.
 *
 * Before this existed, elapsed_ms was a hardcoded 0 on every code path of every
 * server, so failures looked instantaneous in logs.
 */

// shared-args is a path dependency with no vendor dir of its own, so borrow a
// consumer's autoloader — it maps DrupalMcp\SharedArgs\ back to ../src.
require_once __DIR__ . '/../../drupal-ops/vendor/autoload.php';

use DrupalMcp\SharedArgs\ToolClock;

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

/** Stand-in for Mcp\Server\RequestContext — only its non-nullness matters. */
final class FakeRequestContext {}

check('an unstarted clock reports 0 rather than nonsense', function() {
    ToolClock::reset();
    if (ToolClock::elapsedMs() !== 0) {
        fail('expected 0 from an unstarted clock, got ' . ToolClock::elapsedMs());
    }
});

check('elapsed time is measured, not reported as zero', function() {
    ToolClock::reset();
    ToolClock::start(new FakeRequestContext());
    usleep(25_000);
    $elapsed = ToolClock::elapsedMs();
    if ($elapsed < 20) {
        fail("expected at least ~25ms to be measured, got {$elapsed}ms");
    }
    if ($elapsed > 5000) {
        fail("implausible measurement: {$elapsed}ms");
    }
});

check('a top-level call restarts the clock', function() {
    ToolClock::reset();
    ToolClock::start(new FakeRequestContext());
    usleep(30_000);
    ToolClock::start(new FakeRequestContext());
    $elapsed = ToolClock::elapsedMs();
    if ($elapsed > 20) {
        fail("a second top-level call must restart the clock, still reads {$elapsed}ms");
    }
});

check('a nested call does NOT restart the clock', function() {
    // A composite tool such as analyze_config_impact invokes sub-tools without
    // passing its context. Its own timing must survive those inner calls.
    ToolClock::reset();
    ToolClock::start(new FakeRequestContext());
    usleep(30_000);
    ToolClock::start(null);
    ToolClock::start(null);
    $elapsed = ToolClock::elapsedMs();
    if ($elapsed < 25) {
        fail("nested calls reset the outer measurement, reads only {$elapsed}ms");
    }
});

check('a null context starts a clock that is not yet running', function() {
    // Direct instantiation in tests and CLI scripts passes no context.
    ToolClock::reset();
    ToolClock::start(null);
    usleep(15_000);
    if (ToolClock::elapsedMs() < 10) {
        fail('a null context failed to start an idle clock');
    }
});

check('restart() forces a new measurement', function() {
    ToolClock::reset();
    ToolClock::start(null);
    usleep(30_000);
    ToolClock::restart();
    $elapsed = ToolClock::elapsedMs();
    if ($elapsed > 20) {
        fail("restart() did not reset the measurement, reads {$elapsed}ms");
    }
});

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
