<?php

namespace DrupalMcp\Sandbox\Support;

/**
 * Streaming splitter for mysqldump-style SQL scripts.
 *
 * Splits on unquoted semicolons only. A naive explode(';') corrupts any dump
 * whose data contains a semicolon inside a string literal - which for a Drupal
 * dump is essentially guaranteed (serialized config, body text, URLs).
 *
 * Handles: single/double-quoted strings, backslash escapes, doubled quotes,
 * backtick identifiers, `--` and `#` line comments, and /* *\/ block comments.
 * MySQL conditional comments (/*!40101 ... *\/) are deliberately preserved as
 * executable text, because mysqldump relies on them for charset/FK handling.
 *
 * DELIMITER changes (stored procedures/triggers) are NOT supported; a dump
 * containing one is rejected by the caller rather than silently mis-parsed.
 */
class SqlScript {

    /**
     * Yield complete SQL statements one at a time.
     *
     * @return \Generator<string>
     */
    public static function statements(string $path): \Generator {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException("Unable to open SQL script: {$path}");
        }

        $buffer     = '';
        $inSingle   = false;
        $inDouble   = false;
        $inBacktick = false;
        $inBlock    = false;

        try {
            while (($line = fgets($handle)) !== false) {
                $len = strlen($line);

                for ($i = 0; $i < $len; $i++) {
                    $char = $line[$i];
                    $next = $i + 1 < $len ? $line[$i + 1] : '';

                    if ($inBlock) {
                        $buffer .= $char;
                        if ($char === '*' && $next === '/') {
                            $buffer .= $next;
                            $i++;
                            $inBlock = false;
                        }
                        continue;
                    }

                    if (!$inSingle && !$inDouble && !$inBacktick) {
                        // Line comment: skip the rest of the line. MySQL requires
                        // whitespace after `--`, so `5--3` stays arithmetic.
                        $isDashComment = $char === '-'
                            && $next === '-'
                            && ($i + 2 >= $len || ctype_space($line[$i + 2]));

                        if ($isDashComment || $char === '#') {
                            // Keep the line break: without it a statement split
                            // across lines by a trailing comment would have its
                            // tokens glued together ("SELECT 1-- c\nFROM t").
                            $buffer .= "\n";
                            break;
                        }
                        // Block comment. MySQL conditional comments (/*! ... */)
                        // are executable directives, so they stay in the buffer.
                        if ($char === '/' && $next === '*') {
                            $buffer .= $char . $next;
                            $i++;
                            $inBlock = true;
                            continue;
                        }
                        if ($char === ';') {
                            $statement = trim($buffer);
                            if ($statement !== '') {
                                yield $statement;
                            }
                            $buffer = '';
                            continue;
                        }
                    }

                    $buffer .= $char;

                    // A backslash escapes the next character inside a quoted string.
                    if (($inSingle || $inDouble) && $char === '\\' && $next !== '') {
                        $buffer .= $next;
                        $i++;
                        continue;
                    }

                    if ($char === "'" && !$inDouble && !$inBacktick) {
                        $inSingle = !$inSingle;
                    } elseif ($char === '"' && !$inSingle && !$inBacktick) {
                        $inDouble = !$inDouble;
                    } elseif ($char === '`' && !$inSingle && !$inDouble) {
                        $inBacktick = !$inBacktick;
                    }
                }
            }
        } finally {
            fclose($handle);
        }

        $tail = trim($buffer);
        if ($tail !== '') {
            yield $tail;
        }
    }

    /**
     * A DELIMITER directive means the file contains routines this splitter
     * cannot segment correctly. Detect it up front instead of importing a
     * partially-parsed script.
     */
    public static function hasUnsupportedDelimiter(string $path): bool {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        try {
            while (($line = fgets($handle)) !== false) {
                if (preg_match('/^\s*DELIMITER\s+/i', $line)) {
                    return true;
                }
            }
        } finally {
            fclose($handle);
        }
        return false;
    }
}
