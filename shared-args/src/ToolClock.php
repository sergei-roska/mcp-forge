<?php

namespace DrupalMcp\SharedArgs;

/**
 * Measures how long a single tool call takes, for `meta.elapsed_ms`.
 *
 * The MCP servers are long-lived stdio processes, so process start time is useless
 * here — the clock has to restart per tool call. The restart signal is the presence
 * of an MCP RequestContext: the SDK constructs and injects one for every top-level
 * tool call (see ReferenceHandler), while tools that call one another internally
 * pass no context. That distinction keeps a composite tool's timing measured from
 * its own entry rather than being reset by the sub-tools it invokes.
 */
class ToolClock {
    private static ?float $startedAt = null;

    /**
     * Start of a tool call. A non-null context marks a top-level MCP request.
     *
     * Passing null starts the clock only if it is not already running, which keeps
     * nested calls from resetting it while still working for direct instantiation
     * in tests and CLI scripts.
     */
    public static function start(?object $context = null): void {
        if ($context !== null || self::$startedAt === null) {
            self::$startedAt = microtime(true);
        }
    }

    /**
     * Unconditionally restart the clock.
     *
     * For entry points that are known to be top-level but have no RequestContext to
     * inspect — drupal-browser's adapter, whose tools issue one command each.
     */
    public static function restart(): void {
        self::$startedAt = microtime(true);
    }

    /**
     * Milliseconds since the current tool call started, or 0 if never started.
     */
    public static function elapsedMs(): int {
        if (self::$startedAt === null) {
            return 0;
        }

        return (int) round((microtime(true) - self::$startedAt) * 1000);
    }

    /**
     * Forget the current measurement. Intended for tests that assert on timing.
     */
    public static function reset(): void {
        self::$startedAt = null;
    }
}
