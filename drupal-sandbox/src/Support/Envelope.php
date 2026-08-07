<?php

namespace DrupalMcp\Sandbox\Support;

class Envelope {
    public static function ok(string $summary, array $items = [], array $meta = [], array $attributes = []): array {
        return [
            'status' => 'OK',
            'summary' => $summary,
            'meta' => array_merge(['total' => count($items)], $meta),
            'items' => $items,
            'attributes' => $attributes,
        ];
    }

    public static function error(string $code, string $message, ?string $resolution = null, array $context = []): array {
        return [
            'status' => 'ERROR',
            'error' => [
                'code' => $code,
                'message' => $message,
                'resolution' => $resolution ?? 'Check logs or parameters.',
                'context' => $context,
            ],
        ];
    }
}
