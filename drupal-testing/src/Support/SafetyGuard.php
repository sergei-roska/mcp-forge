<?php

namespace DrupalMcp\Testing\Support;

class SafetyGuard {
    public static function resolveExistingPath(
        string $projectRoot,
        string $path,
        array $allowedExtensions = []
    ): string {
        $candidate = self::resolvePath($projectRoot, $path);
        $real = realpath($candidate);
        if ($real === false || !is_file($real)) {
            throw new \InvalidArgumentException("Path does not exist or is not a file: $path");
        }
        self::assertInside($projectRoot, $real);
        self::assertExtension($real, $allowedExtensions);
        return $real;
    }

    public static function resolveWritablePath(
        string $projectRoot,
        string $path,
        array $allowedExtensions = []
    ): string {
        $segments = preg_split('#[\\\\/]#', $path) ?: [];
        if (in_array('..', $segments, true)) {
            throw new \InvalidArgumentException('Parent path segments are not allowed.');
        }
        $candidate = self::resolvePath($projectRoot, $path);
        self::assertInside($projectRoot, $candidate);
        self::assertExtension($candidate, $allowedExtensions);
        return $candidate;
    }

    public static function testDatabaseStatus(?string $databaseUrl = null): array {
        $databaseUrl = $databaseUrl ?: (getenv('SIMPLETEST_DB') ?: null);
        if ($databaseUrl === null || trim($databaseUrl) === '') {
            return [
                'safe' => false,
                'status' => 'MISSING',
                'reason' => 'SIMPLETEST_DB is not configured.',
                'fingerprint' => null,
            ];
        }

        $fingerprint = hash('sha256', $databaseUrl);
        $allowedFingerprints = array_filter(array_map(
            'trim',
            explode(',', getenv('DRUPAL_TESTING_ALLOWED_DB_FINGERPRINTS') ?: '')
        ));
        if (in_array($fingerprint, $allowedFingerprints, true)) {
            return [
                'safe' => true,
                'status' => 'ALLOWLISTED',
                'reason' => 'Database URL fingerprint is explicitly allowlisted.',
                'fingerprint' => $fingerprint,
            ];
        }

        $parts = parse_url($databaseUrl);
        if (!is_array($parts)) {
            return [
                'safe' => false,
                'status' => 'UNSAFE',
                'reason' => 'SIMPLETEST_DB is not a valid database URL.',
                'fingerprint' => $fingerprint,
            ];
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $database = strtolower(ltrim((string) ($parts['path'] ?? ''), '/'));
        $dangerous = preg_match('/prod|production|live|shared|master|primary/', $host . ' ' . $database) === 1;
        $localHosts = ['localhost', '127.0.0.1', '::1', 'db', 'database', 'mysql', 'mariadb', 'postgres'];
        $local = in_array($host, $localHosts, true)
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.localhost');
        $testNamed = preg_match('/test|simpletest|phpunit/', $database) === 1;
        $localOverride = getenv('DRUPAL_TESTING_ALLOW_LOCAL_TEST_DB') === '1';

        if (!$dangerous && $local && ($testNamed || $localOverride)) {
            return [
                'safe' => true,
                'status' => 'LOCAL_TEST_DATABASE',
                'reason' => $testNamed
                    ? 'Database host is local and database name is test-scoped.'
                    : 'Local database was explicitly enabled by DRUPAL_TESTING_ALLOW_LOCAL_TEST_DB.',
                'fingerprint' => $fingerprint,
            ];
        }

        return [
            'safe' => false,
            'status' => 'UNSAFE',
            'reason' => 'Test database is not an approved local test target or allowlisted fingerprint.',
            'fingerprint' => $fingerprint,
        ];
    }

    public static function baseUrlStatus(?string $baseUrl = null): array {
        $baseUrl = $baseUrl ?: (getenv('SIMPLETEST_BASE_URL') ?: null);
        if ($baseUrl === null || trim($baseUrl) === '') {
            return ['safe' => false, 'status' => 'MISSING', 'reason' => 'SIMPLETEST_BASE_URL is not configured.'];
        }

        $parts = parse_url($baseUrl);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return ['safe' => false, 'status' => 'UNSAFE', 'reason' => 'SIMPLETEST_BASE_URL has no valid host.'];
        }

        $allowedHosts = array_filter(array_map(
            'strtolower',
            array_map('trim', explode(',', getenv('DRUPAL_TESTING_ALLOWED_BASE_HOSTS') ?: ''))
        ));
        $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.lndo.site')
            || str_ends_with($host, '.ddev.site');

        if ($local || in_array($host, $allowedHosts, true)) {
            return ['safe' => true, 'status' => $local ? 'LOCAL' : 'ALLOWLISTED', 'reason' => 'Base URL host is approved.'];
        }

        return ['safe' => false, 'status' => 'UNSAFE', 'reason' => 'Base URL host is not local or explicitly allowlisted.'];
    }

    private static function resolvePath(string $projectRoot, string $path): string {
        if ($path === '' || str_contains($path, "\0")) {
            throw new \InvalidArgumentException('Path is empty or invalid.');
        }

        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
            return $path;
        }

        $parts = preg_split('#[\\\\/]#', $path) ?: [];
        if (in_array('..', $parts, true)) {
            throw new \InvalidArgumentException('Parent path segments are not allowed.');
        }

        return rtrim($projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $parts);
    }

    private static function assertInside(string $projectRoot, string $path): void {
        $root = realpath($projectRoot);
        if ($root === false) {
            throw new \InvalidArgumentException('Project root is unavailable.');
        }

        $normalized = str_replace('\\', '/', $path);
        $rootPrefix = rtrim(str_replace('\\', '/', $root), '/') . '/';
        if ($normalized !== rtrim($rootPrefix, '/') && !str_starts_with($normalized . '/', $rootPrefix)) {
            throw new \InvalidArgumentException('Path must stay inside the project root.');
        }
    }

    private static function assertExtension(string $path, array $allowedExtensions): void {
        if ($allowedExtensions === []) {
            return;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedExtensions, true)) {
            throw new \InvalidArgumentException('File extension is not allowed.');
        }
    }
}
