<?php

namespace DrupalMcp\Testing\Adapter;

use DrupalMcp\SharedArgs\LazyProjectRoots;
use DrupalMcp\Testing\Support\ArtifactStore;
use DrupalMcp\Testing\Support\OutcomeClassifier;
use DrupalMcp\Testing\Support\ProcessResult;
use DrupalMcp\Testing\Support\Redactor;
use DrupalMcp\Testing\Support\SafetyGuard;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class TestingAdapter {
    use LazyProjectRoots;

    private ?ArtifactStore $artifactStore = null;
    private ?string $environment = null;

    public function __construct(
        ?string $projectRoot = null,
        ?string $drupalRoot = null,
        private readonly ?string $artifactRoot = null,
        ?array $argv = null,
        ?string $entryPoint = null
    ) {
        $this->initLazyRoots($projectRoot, $drupalRoot, $argv, $entryPoint);
    }

    private function rootResolutionException(string $message): \Exception {
        return new AdapterException($message);
    }

    public function artifacts(): ArtifactStore {
        $this->ensureResolved();
        if ($this->artifactStore === null) {
            $root = $this->artifactRoot
                ?: (getenv('DRUPAL_TESTING_ARTIFACTS_DIR') ?: $this->projectRoot . '/.mcp-artifacts/drupal-testing');
            $maxBytes = max(65536, (int) (getenv('DRUPAL_TESTING_MAX_ARTIFACT_BYTES') ?: 1048576));
            $retentionDays = max(1, (int) (getenv('DRUPAL_TESTING_RETENTION_DAYS') ?: 7));
            $this->artifactStore = new ArtifactStore($root, $maxBytes, $retentionDays);
        }
        return $this->artifactStore;
    }

    public function inspectEnvironment(bool $includeQuality = true): array {
        $this->ensureResolved();

        $phpunit = $this->runnerAvailability('phpunit');
        $autoload = is_file($this->projectRoot . '/vendor/autoload.php');
        $phpunitConfig = $this->findPhpunitConfig();
        $database = SafetyGuard::testDatabaseStatus();
        $baseUrl = SafetyGuard::baseUrlStatus();
        $webdriver = (getenv('MINK_DRIVER_ARGS_WEBDRIVER') ?: getenv('WEBDRIVER_URL') ?: '') !== ''
            || $this->findExecutable('chromedriver') !== null;
        $vitest = $this->runnerAvailability('vitest');
        $jest = $this->runnerAvailability('jest');

        $unitMissing = [];
        if (!$phpunit['available']) {
            $unitMissing[] = 'phpunit runner';
        }
        if (!$autoload) {
            $unitMissing[] = 'vendor/autoload.php';
        }

        $unitAvailable = $unitMissing === [];
        $kernelAvailable = $unitAvailable && $database['safe'];
        $functionalAvailable = $kernelAvailable && $baseUrl['safe'];
        $functionalJavascriptAvailable = $functionalAvailable && $webdriver;

        $capabilities = [
            'unit' => $this->capability($unitAvailable, $unitMissing, [
                'phpunit' => $phpunit,
                'autoload' => $autoload,
                'phpunit_config' => $phpunitConfig,
            ]),
            'kernel' => $this->capability($kernelAvailable, array_merge(
                $unitMissing,
                $database['safe'] ? [] : [$database['reason']]
            ), ['database' => $database]),
            'functional' => $this->capability($functionalAvailable, array_merge(
                $unitMissing,
                $database['safe'] ? [] : [$database['reason']],
                $baseUrl['safe'] ? [] : [$baseUrl['reason']]
            ), ['database' => $database, 'base_url' => $baseUrl]),
            'functional_javascript' => $this->capability($functionalJavascriptAvailable, array_merge(
                $unitMissing,
                $database['safe'] ? [] : [$database['reason']],
                $baseUrl['safe'] ? [] : [$baseUrl['reason']],
                $webdriver ? [] : ['WebDriver or chromedriver']
            ), [
                'database' => $database,
                'base_url' => $baseUrl,
                'webdriver' => $webdriver,
            ]),
            'javascript' => $this->capability(
                $vitest['available'] || $jest['available'],
                $vitest['available'] || $jest['available'] ? [] : ['Vitest or Jest runner'],
                ['vitest' => $vitest, 'jest' => $jest]
            ),
        ];

        $artifactDirectory = $this->artifactRoot
            ?: (getenv('DRUPAL_TESTING_ARTIFACTS_DIR') ?: $this->projectRoot . '/.mcp-artifacts/drupal-testing');

        $result = [
            'project_root' => $this->projectRoot,
            'drupal_root' => $this->drupalRoot,
            'environment' => $this->detectEnvironment(),
            'php_version' => PHP_VERSION,
            'capabilities' => $capabilities,
            'runtime_rung' => 'not_evaluated',
            'runtime_rung_note' => 'Test capabilities are orthogonal to Drupal runtime rungs.',
            'artifact_policy' => [
                'directory' => $artifactDirectory,
                'exists' => is_dir($artifactDirectory),
                'writable' => $this->pathCanBeCreatedOrWritten($artifactDirectory),
                'configured_directory' => $artifactDirectory,
                'retention_days' => max(1, (int) (getenv('DRUPAL_TESTING_RETENTION_DAYS') ?: 7)),
                'max_artifact_bytes' => max(65536, (int) (getenv('DRUPAL_TESTING_MAX_ARTIFACT_BYTES') ?: 1048576)),
            ],
        ];

        if ($includeQuality) {
            $result['quality_analyzers'] = $this->qualityAvailability();
        }

        return $result;
    }

    public function discoverTests(
        bool $includeContrib = false,
        bool $includeJavascript = true,
        ?string $query = null
    ): array {
        $this->ensureResolved();
        $roots = $this->testSearchRoots($includeContrib);
        $tests = [];

        foreach ($roots as $root) {
            if (!is_dir($root)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || !$file->isFile() || $file->isLink()) {
                    continue;
                }
                if ($file->getSize() > 1048576) {
                    continue;
                }

                $path = $file->getRealPath();
                if ($path === false || str_contains(str_replace('\\', '/', $path), '/node_modules/')) {
                    continue;
                }
                $extension = strtolower($file->getExtension());
                $normalizedPath = str_replace('\\', '/', $path);
                if ($extension === 'php'
                    && str_contains($normalizedPath, '/tests/')
                    && str_ends_with($file->getFilename(), 'Test.php')
                ) {
                    $test = $this->parsePhpTest($path);
                    if ($test !== null) {
                        $tests[] = $test;
                    }
                } elseif ($includeJavascript && in_array($extension, ['js', 'jsx', 'ts', 'tsx'], true)
                    && preg_match('/(?:\.test|\.spec)\.(?:js|jsx|ts|tsx)$/', $file->getFilename())
                ) {
                    $tests[] = $this->parseJavascriptTest($path);
                }
            }
        }

        if ($query !== null && $query !== '') {
            $needle = strtolower($query);
            $tests = array_values(array_filter($tests, static function (array $test) use ($needle): bool {
                return str_contains(strtolower(json_encode($test) ?: ''), $needle);
            }));
        }

        usort($tests, static fn(array $a, array $b): int => [$a['module'], $a['file']] <=> [$b['module'], $b['file']]);
        return $tests;
    }

    public function executeTest(
        string $testLevel,
        string $selector,
        ?string $filter,
        ?string $group,
        int $timeout,
        ?string $validationRunId,
        ?int $randomSeed
    ): array {
        $this->ensureResolved();
        $testLevel = strtolower($testLevel);
        $allowedLevels = ['unit', 'kernel', 'functional', 'functional_javascript', 'javascript'];
        if (!in_array($testLevel, $allowedLevels, true)) {
            throw new \InvalidArgumentException('Unsupported test level.');
        }

        $snapshot = $this->inspectEnvironment(false);
        $capability = $snapshot['capabilities'][$testLevel];
        if (!$capability['available']) {
            throw new AdapterException(
                'Test capability is unavailable: ' . implode('; ', $capability['missing_prerequisites'])
            );
        }

        $target = $this->resolveTarget($selector);
        $runner = $testLevel === 'javascript' ? $this->preferredJavascriptRunner() : 'phpunit';
        $startedAt = gmdate(DATE_ATOM);
        $commitHash = $this->commitHash();
        $run = $this->artifacts()->createRun('test', [
            'project_root' => $this->projectRoot,
            'commit_hash' => $commitHash,
            'runner' => $runner,
            'runner_version' => $this->runnerVersion($runner),
            'started_at' => $startedAt,
            'test_selector' => $selector,
            'test_level' => $testLevel,
            'random_seed' => $randomSeed,
            'validation_run_id' => $validationRunId,
            'environment_capability_snapshot' => $snapshot,
        ]);
        $testRunId = $run['test_run_id'];
        $junitPath = $run['artifact_directory'] . '/junit.xml';

        $command = $runner === 'phpunit'
            ? $this->phpunitCommand($target, $filter, $group, $randomSeed, $junitPath)
            : $this->javascriptTestCommand($runner, $target, $filter);

        $this->artifacts()->writeJson($testRunId, 'selected-scope.json', [
            'selector' => $selector,
            'resolved_target' => $target,
            'test_level' => $testLevel,
            'filter' => $filter,
            'group' => $group,
            'validation_run_id' => $validationRunId,
        ]);

        $result = $this->runProcess($command, min(max($timeout, 1), 900));
        $outcome = OutcomeClassifier::classify($result);
        $this->artifacts()->writeText($testRunId, 'stdout.log', $result->stdout);
        $this->artifacts()->writeText($testRunId, 'stderr.log', $result->stderr);
        $this->artifacts()->copyFile($testRunId, 'junit.xml', $junitPath);

        $metadata = array_merge($run, [
            'ended_at' => gmdate(DATE_ATOM),
            'duration_ms' => $result->durationMs,
            'command' => Redactor::value($result->command),
            'exit_code' => $result->exitCode,
            'execution_outcome' => $outcome,
            'timed_out' => $result->timedOut,
            'signaled' => $result->signaled,
        ]);
        $this->artifacts()->writeJson($testRunId, 'metadata.json', $metadata);

        return [
            'test_run_id' => $testRunId,
            'execution_outcome' => $outcome,
            'command' => Redactor::value($result->command),
            'runner' => $runner,
            'runner_version' => $metadata['runner_version'],
            'started_at' => $startedAt,
            'ended_at' => $metadata['ended_at'],
            'duration_ms' => $result->durationMs,
            'exit_code' => $result->exitCode,
            'failure_details' => $outcome === 'PASSED' ? [] : $this->boundedFailureDetails($result),
            'artifact_manifest' => $this->artifacts()->manifest($testRunId),
        ];
    }

    public function executeQualityChecks(
        array $checks,
        array $paths,
        array $changedPaths,
        int $timeout,
        ?string $validationRunId
    ): array {
        $this->ensureResolved();
        $available = $this->qualityAvailability();
        if ($checks === []) {
            $configured = array_filter(array_map(
                'trim',
                explode(',', getenv('DRUPAL_TESTING_QUALITY_CHECKS') ?: '')
            ));
            $checks = $configured !== [] ? $configured : ['composer_validate'];
        }

        $allowed = array_keys($available);
        foreach ($checks as $check) {
            if (!is_string($check) || !in_array($check, $allowed, true)) {
                throw new \InvalidArgumentException('Unsupported quality check: ' . (string) $check);
            }
        }

        $resolvedPaths = [];
        foreach ($paths as $path) {
            if (!is_string($path)) {
                throw new \InvalidArgumentException('Quality paths must be strings.');
            }
            $resolvedPaths[] = $this->resolveTarget($path);
        }

        $snapshot = $this->inspectEnvironment(false);
        $run = $this->artifacts()->createRun('quality', [
            'project_root' => $this->projectRoot,
            'commit_hash' => $this->commitHash(),
            'runner' => 'quality-checks',
            'runner_version' => 'mixed',
            'started_at' => gmdate(DATE_ATOM),
            'test_selector' => $checks,
            'random_seed' => null,
            'validation_run_id' => $validationRunId,
            'environment_capability_snapshot' => $snapshot,
        ]);
        $testRunId = $run['test_run_id'];
        $results = [];
        $overallOutcome = 'PASSED';

        foreach ($checks as $check) {
            if (!$available[$check]['available']) {
                $results[] = [
                    'check' => $check,
                    'status' => 'UNAVAILABLE',
                    'reason' => $available[$check]['reason'],
                    'new_or_changed_findings' => [],
                    'affected_existing_findings' => [],
                    'scope_verified' => false,
                ];
                if ($overallOutcome === 'PASSED') {
                    $overallOutcome = 'ENVIRONMENT_ERROR';
                }
                continue;
            }

            $command = $this->qualityCommand($check, $resolvedPaths);
            $processResult = $this->runProcess($command, min(max($timeout, 1), 900));
            $outcome = OutcomeClassifier::classify($processResult);
            if ($outcome !== 'PASSED' && $overallOutcome === 'PASSED') {
                $overallOutcome = $outcome;
            }
            $findings = $outcome === 'PASSED'
                ? ['new_or_changed' => [], 'affected_existing' => []]
                : $this->classifyQualityFindings(
                    $processResult->stdout . "\n" . $processResult->stderr,
                    $changedPaths
                );
            $results[] = [
                'check' => $check,
                'status' => $outcome === 'PASSED' ? 'PASSED' : 'FAILED',
                'execution_outcome' => $outcome,
                'command' => Redactor::value($command),
                'duration_ms' => $processResult->durationMs,
                'exit_code' => $processResult->exitCode,
                'new_or_changed_findings' => $findings['new_or_changed'],
                'affected_existing_findings' => $findings['affected_existing'],
                'scope_verified' => $changedPaths !== [],
                'scope_note' => $changedPaths === []
                    ? 'No changed_paths were provided; finding scope cannot be verified.'
                    : null,
            ];
            $this->artifacts()->writeText($testRunId, $check . '.stdout.log', $processResult->stdout);
            $this->artifacts()->writeText($testRunId, $check . '.stderr.log', $processResult->stderr);
        }

        $endedAt = gmdate(DATE_ATOM);
        $this->artifacts()->writeJson($testRunId, 'quality-report.json', [
            'checks' => $results,
            'execution_outcome' => $overallOutcome,
            'changed_paths' => $changedPaths,
        ]);
        $this->artifacts()->writeJson($testRunId, 'metadata.json', array_merge($run, [
            'ended_at' => $endedAt,
            'execution_outcome' => $overallOutcome,
            'checks' => $checks,
        ]));

        return [
            'test_run_id' => $testRunId,
            'execution_outcome' => $overallOutcome,
            'checks' => $results,
            'artifact_manifest' => $this->artifacts()->manifest($testRunId),
        ];
    }

    public function qualityAvailability(): array {
        $definitions = [
            'phpcs' => [
                'runner' => 'vendor/bin/phpcs',
                'reason' => 'vendor/bin/phpcs is missing.',
                'baselines' => ['phpcs.xml', 'phpcs.xml.dist'],
            ],
            'phpstan' => [
                'runner' => 'vendor/bin/phpstan',
                'reason' => 'vendor/bin/phpstan is missing.',
                'baselines' => ['phpstan-baseline.neon', 'phpstan.neon', 'phpstan.neon.dist'],
            ],
            'drupal_check' => ['runner' => 'vendor/bin/drupal-check', 'reason' => 'vendor/bin/drupal-check is missing.'],
            'rector_dry_run' => [
                'runner' => 'vendor/bin/rector',
                'reason' => 'vendor/bin/rector is missing.',
                'baselines' => ['rector.php'],
            ],
            'twig_cs' => ['runner' => 'vendor/bin/twig-cs-fixer', 'reason' => 'vendor/bin/twig-cs-fixer is missing.'],
            'eslint' => [
                'runner' => 'node_modules/.bin/eslint',
                'reason' => 'ESLint is missing.',
                'baselines' => ['eslint.config.js', '.eslintrc', '.eslintrc.json', '.eslintrc.js'],
            ],
            'stylelint' => [
                'runner' => 'node_modules/.bin/stylelint',
                'reason' => 'Stylelint is missing.',
                'baselines' => ['stylelint.config.js', '.stylelintrc', '.stylelintrc.json'],
            ],
            'composer_validate' => ['runner' => 'composer', 'reason' => 'Composer is missing.'],
            'composer_audit' => ['runner' => 'composer', 'reason' => 'Composer is missing or network access may be unavailable.'],
        ];

        $result = [];
        foreach ($definitions as $name => $definition) {
            $runner = $definition['runner'];
            $available = str_contains($runner, '/')
                ? is_file($this->projectRoot . '/' . $runner)
                : $this->findExecutable($runner) !== null;
            $baseline = null;
            foreach ($definition['baselines'] ?? [] as $candidate) {
                if (is_file($this->projectRoot . '/' . $candidate)) {
                    $baseline = $candidate;
                    break;
                }
            }
            $result[$name] = [
                'available' => $available,
                'status' => $available ? 'AVAILABLE' : 'MISSING',
                'runner' => $runner,
                'reason' => $available ? null : $definition['reason'],
                'baseline' => $baseline,
                'baseline_status' => isset($definition['baselines'])
                    ? ($baseline === null ? 'NOT_CONFIGURED' : 'CONFIGURED')
                    : 'NOT_APPLICABLE',
                'autofix' => false,
            ];
        }
        return $result;
    }

    public function writeScaffold(string $relativePath, string $content, bool $overwrite): string {
        $this->ensureResolved();
        $path = SafetyGuard::resolveWritablePath(
            $this->projectRoot,
            $relativePath,
            ['php', 'js', 'jsx', 'ts', 'tsx']
        );
        if (is_file($path) && !$overwrite) {
            throw new \InvalidArgumentException('Target file already exists; set overwrite=true explicitly.');
        }
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create scaffold directory.');
        }
        if (file_put_contents($path, $content, LOCK_EX) === false) {
            throw new \RuntimeException('Unable to write scaffold file.');
        }
        return $path;
    }

    public function collectArtifacts(string $testRunId, bool $includeContents, int $maxChars): array {
        return $this->artifacts()->collect($testRunId, $includeContents, min(max($maxChars, 0), 100000));
    }

    private function parsePhpTest(string $path): ?array {
        $content = file_get_contents($path);
        if ($content === false || !preg_match('/\bclass\s+([A-Za-z_][A-Za-z0-9_]*)\b/', $content, $classMatch)) {
            return null;
        }

        $relative = $this->relativePath($path);
        $normalized = str_replace('\\', '/', $relative);
        $level = match (true) {
            str_contains($normalized, '/FunctionalJavascript/') => 'FunctionalJavascript',
            str_contains($normalized, '/Functional/') => 'Functional',
            str_contains($normalized, '/Kernel/') => 'Kernel',
            default => 'Unit',
        };
        preg_match('/\bnamespace\s+([^;]+);/', $content, $namespaceMatch);
        preg_match_all('/public\s+function\s+(test[A-Za-z0-9_]+)\s*\(/', $content, $methodMatches);
        preg_match_all('/@group\s+([A-Za-z0-9_.-]+)/', $content, $docGroups);
        preg_match_all('/#\[\s*Group\s*\(\s*[\'"]([^\'"]+)[\'"]\s*\)\s*\]/', $content, $attributeGroups);
        preg_match_all('/@covers(?:DefaultClass)?\s+([^\s*]+)/', $content, $covers);

        return [
            'id' => hash('sha256', $relative),
            'runner' => 'phpunit',
            'test_level' => $level,
            'class' => $classMatch[1],
            'fqcn' => isset($namespaceMatch[1]) ? trim($namespaceMatch[1]) . '\\' . $classMatch[1] : $classMatch[1],
            'methods' => array_values(array_unique($methodMatches[1] ?? [])),
            'groups' => array_values(array_unique(array_merge($docGroups[1] ?? [], $attributeGroups[1] ?? []))),
            'file' => $relative,
            'module' => $this->moduleFromPath($normalized),
            'source_associations' => array_values(array_unique($covers[1] ?? [])),
            'estimated_cost' => $this->estimatedCost($level),
        ];
    }

    private function parseJavascriptTest(string $path): array {
        $content = file_get_contents($path) ?: '';
        preg_match_all('/\b(?:describe|it|test)\s*\(\s*[\'"]([^\'"]+)[\'"]/', $content, $matches);
        $relative = $this->relativePath($path);
        return [
            'id' => hash('sha256', $relative),
            'runner' => $this->preferredJavascriptRunner(false),
            'test_level' => 'JavaScript',
            'class' => null,
            'fqcn' => null,
            'methods' => array_values(array_unique($matches[1] ?? [])),
            'groups' => [],
            'file' => $relative,
            'module' => $this->moduleFromPath(str_replace('\\', '/', $relative)),
            'source_associations' => [],
            'estimated_cost' => $this->estimatedCost('JavaScript'),
        ];
    }

    private function testSearchRoots(bool $includeContrib): array {
        $roots = [];
        foreach ([$this->drupalRoot . '/modules/custom', $this->drupalRoot . '/themes/custom', $this->projectRoot . '/tests'] as $path) {
            if (is_dir($path)) {
                $roots[] = $path;
            }
        }
        if ($includeContrib) {
            foreach ([$this->drupalRoot . '/modules/contrib', $this->drupalRoot . '/themes/contrib'] as $path) {
                if (is_dir($path)) {
                    $roots[] = $path;
                }
            }
        }
        return array_values(array_unique($roots));
    }

    private function moduleFromPath(string $path): string {
        if (preg_match('#/(?:modules|themes)/(?:custom|contrib)/([^/]+)/#', $path, $match)) {
            return $match[1];
        }
        return 'project';
    }

    private function estimatedCost(string $level): array {
        $seconds = match (strtolower($level)) {
            'unit' => 2,
            'kernel' => 15,
            'functional' => 45,
            'functionaljavascript' => 90,
            'javascript' => 10,
            default => 30,
        };
        return ['relative' => $seconds <= 10 ? 'low' : ($seconds <= 45 ? 'medium' : 'high'), 'seconds' => $seconds];
    }

    private function capability(bool $available, array $missing, array $evidence): array {
        return [
            'available' => $available,
            'status' => $available ? 'AVAILABLE' : 'BLOCKED',
            'missing_prerequisites' => array_values(array_unique(array_filter($missing))),
            'evidence' => $evidence,
        ];
    }

    private function runnerAvailability(string $runner): array {
        $relative = match ($runner) {
            'phpunit' => 'vendor/bin/phpunit',
            'vitest' => 'node_modules/.bin/vitest',
            'jest' => 'node_modules/.bin/jest',
            default => $runner,
        };
        $path = str_contains($relative, '/') ? $this->projectRoot . '/' . $relative : $this->findExecutable($relative);
        return [
            'available' => $path !== null && is_file($path),
            'path' => $path !== null && is_file($path) ? $path : null,
            'version' => $this->runnerVersion($runner),
        ];
    }

    private function runnerVersion(string $runner): ?string {
        if ($runner === 'phpunit') {
            $lock = $this->readJson($this->projectRoot . '/composer.lock');
            foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
                if (($package['name'] ?? '') === 'phpunit/phpunit') {
                    return (string) ($package['version'] ?? 'unknown');
                }
            }
            return null;
        }

        $package = $this->readJson($this->projectRoot . '/package.json');
        $dependencies = array_merge($package['dependencies'] ?? [], $package['devDependencies'] ?? []);
        return isset($dependencies[$runner]) ? (string) $dependencies[$runner] : null;
    }

    private function preferredJavascriptRunner(bool $required = true): string {
        if ($this->runnerAvailability('vitest')['available']) {
            return 'vitest';
        }
        if ($this->runnerAvailability('jest')['available']) {
            return 'jest';
        }
        if ($required) {
            throw new AdapterException('No supported JavaScript test runner is available.');
        }
        return 'unknown';
    }

    private function findPhpunitConfig(): ?string {
        foreach (['phpunit.xml', 'phpunit.xml.dist', 'core/phpunit.xml.dist'] as $relative) {
            $path = $this->projectRoot . '/' . $relative;
            if (is_file($path)) {
                return $path;
            }
            $drupalPath = $this->drupalRoot . '/' . $relative;
            if (is_file($drupalPath)) {
                return $drupalPath;
            }
        }
        return null;
    }

    private function detectEnvironment(): string {
        if ($this->environment !== null) {
            return $this->environment;
        }
        if (is_file($this->projectRoot . '/.lando.yml') && $this->findExecutable('lando') !== null) {
            return $this->environment = 'lando';
        }
        if (is_dir($this->projectRoot . '/.ddev') && $this->findExecutable('ddev') !== null) {
            return $this->environment = 'ddev';
        }
        return $this->environment = 'local';
    }

    private function phpunitCommand(
        string $target,
        ?string $filter,
        ?string $group,
        ?int $randomSeed,
        string $junitPath
    ): array {
        $binary = 'vendor/bin/phpunit';
        $command = $this->prefixCommand([$binary]);
        $config = $this->findPhpunitConfig();
        if ($config !== null) {
            $command[] = '--configuration';
            $command[] = $config;
        }
        $command[] = '--log-junit';
        $command[] = $junitPath;
        if ($filter !== null && $filter !== '') {
            $command[] = '--filter';
            $command[] = $filter;
        }
        if ($group !== null && $group !== '') {
            if (!preg_match('/^[A-Za-z0-9_.:-]+$/', $group)) {
                throw new \InvalidArgumentException('Test group contains unsupported characters.');
            }
            $command[] = '--group';
            $command[] = $group;
        }
        if ($randomSeed !== null) {
            $command[] = '--order-by=random';
            $command[] = '--random-order-seed=' . $randomSeed;
        }
        $command[] = $target;
        return $command;
    }

    private function javascriptTestCommand(string $runner, string $target, ?string $filter): array {
        $relativeTarget = $this->relativePath($target);
        if ($runner === 'vitest') {
            $command = $this->prefixCommand(['node_modules/.bin/vitest', 'run', $relativeTarget]);
            if ($filter !== null && $filter !== '') {
                $command[] = '-t';
                $command[] = $filter;
            }
            return $command;
        }

        $command = $this->prefixCommand(['node_modules/.bin/jest', $relativeTarget]);
        if ($filter !== null && $filter !== '') {
            $command[] = '--testNamePattern';
            $command[] = $filter;
        }
        return $command;
    }

    private function qualityCommand(string $check, array $paths): array {
        $relativePaths = array_map(fn(string $path): string => $this->relativePath($path), $paths);
        return match ($check) {
            'phpcs' => $this->prefixCommand(array_merge(
                ['vendor/bin/phpcs', '--standard=Drupal,DrupalPractice'],
                $relativePaths !== [] ? $relativePaths : ['web/modules/custom', 'web/themes/custom']
            )),
            'phpstan' => $this->prefixCommand(array_merge(['vendor/bin/phpstan', 'analyse', '--no-progress'], $relativePaths)),
            'drupal_check' => $this->prefixCommand(array_merge(['vendor/bin/drupal-check'], $relativePaths)),
            'rector_dry_run' => $this->prefixCommand(array_merge(['vendor/bin/rector', 'process', '--dry-run'], $relativePaths)),
            'twig_cs' => $this->prefixCommand(array_merge(['vendor/bin/twig-cs-fixer', 'lint'], $relativePaths)),
            'eslint' => $this->prefixCommand(array_merge(['node_modules/.bin/eslint'], $relativePaths)),
            'stylelint' => $this->prefixCommand(array_merge(['node_modules/.bin/stylelint'], $relativePaths)),
            'composer_validate' => $this->prefixCommand(['composer', 'validate', '--no-interaction']),
            'composer_audit' => $this->prefixCommand(['composer', 'audit', '--no-interaction']),
            default => throw new \InvalidArgumentException("Unsupported quality check: $check"),
        };
    }

    private function prefixCommand(array $command): array {
        $environment = $this->detectEnvironment();
        if ($environment === 'lando') {
            $executable = (string) ($command[0] ?? '');
            $arguments = array_slice($command, 1);
            if (str_starts_with($executable, 'vendor/bin/')) {
                return array_merge(['lando', basename($executable)], $arguments);
            }
            if (str_starts_with($executable, 'node_modules/.bin/')) {
                return array_merge(['lando', 'npm', 'exec', basename($executable), '--'], $arguments);
            }
            return array_merge(['lando'], $command);
        }
        if ($environment === 'ddev') {
            return array_merge(['ddev', 'exec'], $command);
        }
        return $this->localizeCommand($command);
    }

    private function localizeCommand(array $command): array {
        if (!isset($command[0]) || !str_contains($command[0], '/')) {
            return $command;
        }

        $relative = ltrim($command[0], '/');
        $candidate = $this->projectRoot . '/' . $relative;
        if (!is_file($candidate)) {
            return $command;
        }
        $arguments = array_slice($command, 1);
        if (str_starts_with($relative, 'vendor/bin/')) {
            return array_merge([PHP_BINARY, $candidate], $arguments);
        }
        return array_merge([$candidate], $arguments);
    }

    private function runProcess(array $command, int $timeout): ProcessResult {
        $process = new Process($command, $this->projectRoot, null, null, $timeout);
        $started = microtime(true);
        $timedOut = false;
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            $timedOut = true;
            if ($process->isRunning()) {
                $process->stop(1.0);
            }
        } catch (\Throwable $e) {
            return new ProcessResult(
                $command,
                127,
                '',
                $e->getMessage(),
                (int) round((microtime(true) - $started) * 1000),
                false,
                false
            );
        }

        return new ProcessResult(
            $command,
            $process->getExitCode(),
            $process->getOutput(),
            $process->getErrorOutput(),
            (int) round((microtime(true) - $started) * 1000),
            $timedOut,
            $process->hasBeenSignaled()
        );
    }

    private function resolveTarget(string $selector): string {
        if ($selector === '') {
            throw new \InvalidArgumentException('A test or quality target is required.');
        }

        $candidate = str_starts_with($selector, '/')
            ? $selector
            : $this->projectRoot . '/' . str_replace('\\', '/', $selector);
        $real = realpath($candidate);
        if ($real === false || (!is_file($real) && !is_dir($real))) {
            throw new \InvalidArgumentException("Target does not exist: $selector");
        }

        $root = rtrim(str_replace('\\', '/', realpath($this->projectRoot) ?: $this->projectRoot), '/') . '/';
        $normalized = str_replace('\\', '/', $real);
        if (!str_starts_with($normalized . '/', $root)) {
            throw new \InvalidArgumentException('Target must stay inside the project root.');
        }
        return $real;
    }

    private function findExecutable(string $name): ?string {
        if (str_contains($name, '/') || str_contains($name, '\\')) {
            return is_file($name) && is_executable($name) ? $name : null;
        }
        foreach (explode(PATH_SEPARATOR, getenv('PATH') ?: '') as $directory) {
            $candidate = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $name;
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    private function pathCanBeCreatedOrWritten(string $path): bool {
        if (is_dir($path)) {
            return is_writable($path);
        }

        $parent = dirname($path);
        while (!is_dir($parent)) {
            $next = dirname($parent);
            if ($next === $parent) {
                return false;
            }
            $parent = $next;
        }
        return is_writable($parent);
    }

    private function readJson(string $path): array {
        if (!is_file($path)) {
            return [];
        }
        $content = file_get_contents($path);
        if ($content === false) {
            return [];
        }
        $decoded = json_decode($content, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function relativePath(string $path): string {
        $root = rtrim(str_replace('\\', '/', $this->projectRoot), '/');
        $normalized = str_replace('\\', '/', $path);
        return ltrim(str_starts_with($normalized, $root) ? substr($normalized, strlen($root)) : $normalized, '/');
    }

    private function commitHash(): ?string {
        $git = $this->projectRoot . '/.git';
        $head = $git . '/HEAD';
        if (!is_file($head)) {
            return null;
        }
        $content = trim((string) file_get_contents($head));
        if (preg_match('/^[a-f0-9]{40}$/', $content)) {
            return $content;
        }
        if (str_starts_with($content, 'ref: ')) {
            $ref = $git . '/' . substr($content, 5);
            if (is_file($ref)) {
                $hash = trim((string) file_get_contents($ref));
                return preg_match('/^[a-f0-9]{40}$/', $hash) ? $hash : null;
            }
        }
        return null;
    }

    private function boundedFailureDetails(ProcessResult $result): array {
        $combined = trim(Redactor::text($result->stderr . "\n" . $result->stdout));
        return [
            'excerpt' => substr($combined, 0, 8000),
            'truncated' => strlen($combined) > 8000,
        ];
    }

    private function classifyQualityFindings(string $output, array $changedPaths): array {
        $changed = array_map(
            static fn(string $path): string => ltrim(str_replace('\\', '/', $path), '/'),
            array_filter($changedPaths, 'is_string')
        );
        $newOrChanged = [];
        $existing = [];

        foreach (preg_split('/\R/', Redactor::text($output)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || strlen($line) > 2000) {
                continue;
            }
            $normalized = str_replace('\\', '/', $line);
            $matchesChanged = false;
            foreach ($changed as $path) {
                if ($path !== '' && str_contains($normalized, $path)) {
                    $matchesChanged = true;
                    break;
                }
            }
            if ($matchesChanged) {
                $newOrChanged[] = $line;
            } else {
                $existing[] = $line;
            }
        }

        return [
            'new_or_changed' => array_slice($newOrChanged, 0, 200),
            'affected_existing' => array_slice($existing, 0, 200),
        ];
    }
}
