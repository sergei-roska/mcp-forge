<?php

namespace DrupalMcp\Testing\Support;

class Redactor {
    private const REDACTED = '[REDACTED]';

    public static function text(string $value): string {
        $patterns = [
            '/(authorization\s*:\s*(?:bearer|basic)\s+)[^\s]+/i',
            '/((?:password|passwd|pwd|token|secret|api[_-]?key|cookie|session(?:id)?)\s*[=:]\s*)[^\s,;]+/i',
            '#(https?://[^:/\s]+:)[^@\s]+@#i',
            '#((?:mysql|pgsql|postgres|mariadb)://[^:/\s]+:)[^@\s]+@#i',
            '/("(?:password|token|secret|cookie|api[_-]?key)"\s*:\s*")[^"]*(")/i',
        ];

        foreach ($patterns as $pattern) {
            $value = preg_replace($pattern, '$1' . self::REDACTED . '$2', $value) ?? $value;
        }

        return $value;
    }

    public static function value(mixed $value, ?string $key = null): mixed {
        if ($key !== null && preg_match('/password|passwd|pwd|token|secret|cookie|authorization|api[_-]?key/i', $key)) {
            return self::REDACTED;
        }

        if (is_string($value)) {
            return self::text($value);
        }

        if (is_array($value)) {
            $redacted = [];
            foreach ($value as $itemKey => $itemValue) {
                $redacted[$itemKey] = self::value($itemValue, is_string($itemKey) ? $itemKey : null);
            }
            return $redacted;
        }

        return $value;
    }
}
