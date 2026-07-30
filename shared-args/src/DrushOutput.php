<?php

namespace DrupalMcp\SharedArgs;

/**
 * Extracts the JSON payload from Drush stdout.
 *
 * Local dev wrappers write housekeeping text to stdout around the payload. The one
 * that matters: with the appserver container stopped, `lando drush` starts a one-off
 * container, runs the command successfully, removes the container, and appends
 * "Going to remove <container>" to stdout — so the stream looks like
 *
 *     {"items":[...]}
 *     Going to remove busapsp_appserver_1
 *
 * Decoding that whole stream fails, which used to be reported as
 * DRUPAL_BOOTSTRAP_FAILED even though Drush had answered correctly. The false
 * failure lands exactly when a site is being recovered, which is the worst moment
 * for a tool to claim the site is unreachable.
 */
class DrushOutput {
    /**
     * Return the substring of $output that is valid JSON, or null if there is none.
     *
     * The full stream is tried first, so well-behaved output is returned untouched.
     */
    public static function extractJson(string $output): ?string {
        $output = trim($output);
        if ($output === '') {
            return null;
        }

        if (self::isJson($output)) {
            return $output;
        }

        // Payloads are emitted on a single line, so the noise is on its own lines.
        // Longest first: a nested structure must win over a fragment of itself.
        $lines = array_map('trim', explode("\n", $output));
        usort($lines, fn($a, $b) => strlen($b) <=> strlen($a));
        foreach ($lines as $line) {
            if ($line === '' || !str_starts_with($line, '{') && !str_starts_with($line, '[')) {
                continue;
            }
            if (self::isJson($line)) {
                return $line;
            }
        }

        // Fall back to the widest bracketed span, for pretty-printed payloads.
        foreach ([['{', '}'], ['[', ']']] as [$open, $close]) {
            $start = strpos($output, $open);
            $end   = strrpos($output, $close);
            if ($start === false || $end === false || $end <= $start) {
                continue;
            }
            $candidate = substr($output, $start, $end - $start + 1);
            if (self::isJson($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private static function isJson(string $candidate): bool {
        json_decode($candidate, true);

        return json_last_error() === JSON_ERROR_NONE;
    }
}
