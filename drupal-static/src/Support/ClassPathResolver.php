<?php

namespace DrupalMcp\Static\Support;

/**
 * Resolves Drupal FQCNs to source files using PSR-4 module namespaces.
 *
 * Drupal modules map Drupal\{module}\Foo\Bar → {module_path}/src/Foo/Bar.php.
 * Short class-name matches alone are never treated as authoritative.
 */
class ClassPathResolver {
    /**
     * Rank file candidates for a fully-qualified class name.
     *
     * @param string $fqcn Fully-qualified class name (optionally with ::method).
     * @param array $symbols Symbols from FileAdapter::scanSymbols().
     * @param array|null $allowedTypes Restrict to symbol types (e.g. ['form','controller']). Null = any class-like.
     *
     * @return array{
     *   file_path: ?string,
     *   confidence: float,
     *   ambiguous: bool,
     *   candidates: list<array{file_path: string, fqcn: string, confidence: float, reason: string}>
     * }
     */
    public static function resolve(string $fqcn, array $symbols, ?array $allowedTypes = null): array {
        $fqcn = ltrim(explode('::', $fqcn)[0], '\\');
        if ($fqcn === '') {
            return [
                'file_path' => null,
                'confidence' => 0.0,
                'ambiguous' => false,
                'candidates' => [],
            ];
        }

        $shortName = self::shortName($fqcn);
        $expectedSuffix = self::psr4PathSuffix($fqcn);
        $moduleName = self::moduleNameFromFqcn($fqcn);

        $candidates = [];
        $seen = [];

        foreach ($symbols as $s) {
            if ($allowedTypes !== null && !in_array($s['type'], $allowedTypes, true)) {
                continue;
            }

            $symbolFqcn = $s['fqcn'] ?? '';
            $symbolShort = $s['name'] ?? '';
            $file = $s['file'] ?? '';
            if ($file === '' || isset($seen[$file])) {
                continue;
            }

            $score = null;
            $reason = null;

            if ($symbolFqcn !== '' && strcasecmp($symbolFqcn, $fqcn) === 0) {
                $score = 1.0;
                $reason = 'exact_fqcn';
            } elseif ($expectedSuffix !== null && self::pathEndsWith($file, $expectedSuffix)) {
                $score = 0.98;
                $reason = 'psr4_path';
            } elseif ($symbolShort === $shortName && $moduleName !== null && str_contains($file, '/' . $moduleName . '/')) {
                $score = 0.7;
                $reason = 'module_path_and_short_name';
            } elseif ($symbolShort === $shortName) {
                $score = 0.35;
                $reason = 'short_name_only';
            }

            if ($score === null) {
                continue;
            }

            $seen[$file] = true;
            $candidates[] = [
                'file_path' => $file,
                'fqcn' => $symbolFqcn !== '' ? $symbolFqcn : $fqcn,
                'confidence' => $score,
                'reason' => $reason,
            ];
        }

        // Also surface a synthetic PSR-4 candidate if the expected file exists on disk
        // but was missed by the symbol scanner (e.g. unexpected base class).
        if ($expectedSuffix !== null) {
            foreach ($symbols as $s) {
                $file = $s['file'] ?? '';
                if ($file !== '' && self::pathEndsWith($file, $expectedSuffix) && !isset($seen[$file])) {
                    $seen[$file] = true;
                    $candidates[] = [
                        'file_path' => $file,
                        'fqcn' => $fqcn,
                        'confidence' => 0.98,
                        'reason' => 'psr4_path',
                    ];
                    break;
                }
            }
        }

        usort($candidates, static function (array $a, array $b): int {
            return $b['confidence'] <=> $a['confidence']
                ?: strcmp($a['file_path'], $b['file_path']);
        });

        if ($candidates === []) {
            return [
                'file_path' => null,
                'confidence' => 0.4,
                'ambiguous' => false,
                'candidates' => [],
            ];
        }

        $top = $candidates[0];
        $highConfidence = array_values(array_filter(
            $candidates,
            static fn(array $c): bool => $c['confidence'] >= 0.95
        ));

        // Authoritative only when exactly one high-confidence match (exact FQCN or PSR-4 path).
        if (count($highConfidence) === 1) {
            return [
                'file_path' => $highConfidence[0]['file_path'],
                'confidence' => $highConfidence[0]['confidence'],
                'ambiguous' => false,
                // Exact/PSR-4 hit is authoritative; do not flood with short-name collisions.
                'candidates' => [],
            ];
        }

        // Multiple high-confidence hits, or only weak short-name hits: do not guess.
        return [
            'file_path' => null,
            'confidence' => $top['confidence'],
            'ambiguous' => true,
            'candidates' => $candidates,
        ];
    }

    /**
     * Derive the PSR-4 path suffix under src/ for a Drupal module FQCN.
     * Drupal\{module}\Form\SettingsForm → /{module}/src/Form/SettingsForm.php
     */
    public static function psr4PathSuffix(string $fqcn): ?string {
        $fqcn = ltrim($fqcn, '\\');
        if (!preg_match('/^Drupal\\\\([A-Za-z0-9_]+)\\\\(.+)$/', $fqcn, $m)) {
            return null;
        }
        $module = $m[1];
        $relative = str_replace('\\', '/', $m[2]) . '.php';
        return '/' . $module . '/src/' . $relative;
    }

    public static function moduleNameFromFqcn(string $fqcn): ?string {
        $fqcn = ltrim($fqcn, '\\');
        if (!preg_match('/^Drupal\\\\([A-Za-z0-9_]+)\\\\/', $fqcn, $m)) {
            return null;
        }
        return $m[1];
    }

    public static function shortName(string $fqcn): string {
        $parts = explode('\\', ltrim($fqcn, '\\'));
        return (string) end($parts);
    }

    private static function pathEndsWith(string $path, string $suffix): bool {
        $path = str_replace('\\', '/', $path);
        $suffix = str_replace('\\', '/', $suffix);
        return str_ends_with($path, $suffix);
    }
}
