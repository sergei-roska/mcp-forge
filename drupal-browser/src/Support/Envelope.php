<?php

namespace DrupalMcp\Browser\Support;

use DrupalMcp\SharedArgs\ToolClock;

class Envelope {
    public static function ok(string $summary, array $data = [], array $counts = [], array $meta = []): array {
        return [
            'ok' => true,
            'summary' => $summary,
            'data' => $data,
            'counts' => array_merge([
                'returned' => count($data),
                'total' => count($data),
                'truncated' => false
            ], $counts),
            'meta' => array_merge([
                'server' => 'drupal-browser',
                'tool' => 'unknown',
                'execution' => 'playwright',
                'elapsed_ms' => ToolClock::elapsedMs()
            ], $meta),
            'errors' => []
        ];
    }

    public static function error(string $code, string $message, string $hint, array $meta = []): array {
        return [
            'ok' => false,
            'summary' => $message,
            'data' => [],
            'counts' => [
                'returned' => 0,
                'total' => 0,
                'truncated' => false
            ],
            'meta' => array_merge([
                'server' => 'drupal-browser',
                'tool' => 'unknown',
                'execution' => 'playwright',
                'elapsed_ms' => ToolClock::elapsedMs()
            ], $meta),
            'errors' => [
                [
                    'code' => $code,
                    'message' => $message,
                    'hint' => $hint
                ]
            ]
        ];
    }
}
