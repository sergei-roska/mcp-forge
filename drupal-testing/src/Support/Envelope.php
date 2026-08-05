<?php

namespace DrupalMcp\Testing\Support;

use DrupalMcp\SharedArgs\ToolClock;

class Envelope {
    public static function ok(
        string $summary,
        array $data = [],
        array $counts = [],
        array $meta = [],
        array $warnings = []
    ): array {
        return [
            'ok' => true,
            'summary' => $summary,
            'data' => $data,
            'counts' => array_merge([
                'returned' => count($data),
                'total' => count($data),
                'truncated' => false,
            ], $counts),
            'meta' => array_merge([
                'server' => 'drupal-testing',
                'tool' => 'unknown',
                'execution' => 'filesystem',
                'elapsed_ms' => ToolClock::elapsedMs(),
            ], $meta),
            'warnings' => $warnings,
            'errors' => [],
        ];
    }

    public static function error(
        string $code,
        string $message,
        string $hint,
        array $meta = [],
        array $details = []
    ): array {
        return [
            'ok' => false,
            'summary' => $message,
            'data' => [],
            'counts' => [
                'returned' => 0,
                'total' => 0,
                'truncated' => false,
            ],
            'meta' => array_merge([
                'server' => 'drupal-testing',
                'tool' => 'unknown',
                'execution' => 'none',
                'elapsed_ms' => ToolClock::elapsedMs(),
            ], $meta),
            'warnings' => [],
            'errors' => [[
                'code' => $code,
                'message' => $message,
                'hint' => $hint,
                'details' => $details,
            ]],
        ];
    }
}
