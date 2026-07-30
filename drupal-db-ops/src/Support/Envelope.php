<?php

namespace DrupalMcp\DbOps\Support;

use DrupalMcp\SharedArgs\ToolClock;

class Envelope {
    public static function ok(string $summary, array $data = [], array $counts = [], array $meta = []): array {
        return [
            'ok'     => true,
            'summary' => $summary,
            'data'   => $data,
            'counts' => array_merge([
                'returned'  => count($data),
                'total'     => count($data),
                'truncated' => false
            ], $counts),
            'meta'   => array_merge([
                'server'    => 'drupal-db-ops',
                'tool'      => 'unknown',
                'execution' => 'pdo',
                'elapsed_ms' => ToolClock::elapsedMs()
            ], $meta),
            'errors' => []
        ];
    }

    public static function error(string $code, string $message, string $hint, array $meta = []): array {
        return [
            'ok'      => false,
            'summary' => $message,
            'data'    => [],
            'counts'  => [
                'returned'  => 0,
                'total'     => 0,
                'truncated' => false
            ],
            'meta'    => array_merge([
                'server'    => 'drupal-db-ops',
                'tool'      => 'unknown',
                'execution' => 'pdo',
                'elapsed_ms' => ToolClock::elapsedMs()
            ], $meta),
            'errors'  => [
                [
                    'code'    => $code,
                    'message' => $message,
                    'hint'    => $hint
                ]
            ]
        ];
    }

    public static function safeTranslate(string $message, mixed $variables): string {
        if (!is_array($variables)) {
            return $message;
        }
        $safeVars = [];
        foreach ($variables as $k => $v) {
            if (is_scalar($v)) {
                $safeVars[$k] = (string) $v;
            } elseif (is_null($v)) {
                $safeVars[$k] = '';
            } elseif (is_object($v)) {
                if ($v instanceof \__PHP_Incomplete_Class) {
                    $safeVars[$k] = json_encode((array) $v);
                } elseif (method_exists($v, '__toString')) {
                    $safeVars[$k] = (string) $v;
                } else {
                    $safeVars[$k] = json_encode((array) $v);
                }
            } else {
                $safeVars[$k] = json_encode($v);
            }
        }
        return strip_tags(strtr($message, $safeVars));
    }

    /**
     * Whether a failure is "this table does not exist" rather than a real error.
     *
     * The `watchdog` table is absent whenever dblog is uninstalled or logging is
     * routed to syslog/monolog. That is a configuration fact, not a fault, and it
     * must not be reported as an empty log — nor as an opaque internal error.
     */
    public static function isMissingTable(\Throwable $e): bool {
        // MySQL 1146 / SQLSTATE 42S02, PostgreSQL SQLSTATE 42P01.
        if (in_array((string) $e->getCode(), ['42S02', '42P01', '1146'], true)) {
            return true;
        }

        $message = $e->getMessage();

        // Message fallbacks must stay table-specific. A bare "does not exist" also
        // matches PostgreSQL's missing-*column* error (42703), which is a real fault.
        return str_contains($message, 'Base table or view not found')
            || (str_contains($message, 'relation') && str_contains($message, 'does not exist'));
    }
}
