<?php

namespace DrupalMcp\Static\Tools;

use DrupalMcp\Static\Adapter\FileAdapter;
use DrupalMcp\Static\Support\Envelope;
use Mcp\Attribute\Schema;
use Mcp\Server\RequestContext;

/**
 * Classifies Git changeset into Drupal surfaces and maps required specialist audit routes.
 */
class ClassifyChangeset {
    private FileAdapter $adapter;

    public function __construct(FileAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Git diff mode: 'staged', 'worktree' (default), or 'range'")]
        ?string $mode = 'worktree',
        #[Schema(description: "Base commit/branch when mode is 'range'")]
        ?string $base = null,
        #[Schema(description: "Head commit/branch when mode is 'range'")]
        ?string $head = null,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);
        $projectRoot = $this->adapter->getProjectRoot();

        $mode = $mode ?? 'worktree';

        $diffArgs = ['diff', '--name-status'];
        $numstatArgs = ['diff', '--numstat'];

        if ($mode === 'staged') {
            $diffArgs[] = '--cached';
            $numstatArgs[] = '--cached';
        } elseif ($mode === 'range') {
            if ($base && $head) {
                $diffArgs[] = "{$base}..{$head}";
                $numstatArgs[] = "{$base}..{$head}";
            } elseif ($base) {
                $diffArgs[] = $base;
                $numstatArgs[] = $base;
            }
        }

        $res = $this->runGitCommand($diffArgs, $projectRoot);
        if ($res['code'] !== 0) {
            return Envelope::error(
                'GIT_NOT_REPOSITORY',
                "Git command failed in {$projectRoot}: " . trim($res['stderr']),
                "Ensure directory is a valid git repository.",
                ['tool' => 'classify_changeset', 'cmd' => $res['cmd']]
            );
        }

        // Parse line stats from numstat
        $numstatRes = $this->runGitCommand($numstatArgs, $projectRoot);
        $lineStats = $this->parseNumstat($numstatRes['stdout']);

        $lines = explode("\n", trim($res['stdout']));
        $changes = [];
        $surfaces = [];
        $requiredSpecialists = [];
        $optionalSpecialists = [];
        $processedPaths = [];

        foreach ($lines as $line) {
            if (empty(trim($line))) continue;

            $parts = explode("\t", trim($line));
            $statusCode = $parts[0] ?? 'M';

            $fromPath = null;
            if (str_starts_with($statusCode, 'R') || str_starts_with($statusCode, 'C')) {
                $fromPath = $parts[1] ?? null;
                $filePath = $parts[2] ?? '';
                $status = str_starts_with($statusCode, 'R') ? 'R' : 'C';
            } else {
                $filePath = $parts[1] ?? '';
                $status = substr($statusCode, 0, 1);
            }

            if (empty($filePath)) continue;

            $processedPaths[$filePath] = true;
            $surfaceClass = $this->classifyFile($filePath);
            $surfaces[$surfaceClass][] = $filePath;

            $specialists = $this->mapSpecialists($surfaceClass);
            foreach ($specialists['required'] as $req) {
                if (!in_array($req, $requiredSpecialists, true)) {
                    $requiredSpecialists[] = $req;
                }
            }
            foreach ($specialists['optional'] as $opt) {
                if (!in_array($opt, $optionalSpecialists, true)) {
                    $optionalSpecialists[] = $opt;
                }
            }

            // null, not 0: a path missing from numstat has unknown line counts, and
            // reporting 0 would read as "nothing changed".
            $stats = $lineStats[$filePath] ?? ['added' => null, 'deleted' => null];

            $record = [
                'status' => $status,
                'path' => $filePath,
                'surface' => $surfaceClass,
                'lines_added' => $stats['added'],
                'lines_deleted' => $stats['deleted'],
            ];
            if ($fromPath !== null) {
                $record['from'] = $fromPath;
            }

            $changes[] = $record;
        }

        // Include untracked files for worktree mode
        if ($mode === 'worktree') {
            $untrackedRes = $this->runGitCommand(['ls-files', '--others', '--exclude-standard'], $projectRoot);
            if ($untrackedRes['code'] === 0 && !empty(trim($untrackedRes['stdout']))) {
                $untrackedLines = explode("\n", trim($untrackedRes['stdout']));
                foreach ($untrackedLines as $untrackedPath) {
                    $untrackedPath = trim($untrackedPath);
                    if (empty($untrackedPath) || isset($processedPaths[$untrackedPath])) continue;

                    $surfaceClass = $this->classifyFile($untrackedPath);
                    $surfaces[$surfaceClass][] = $untrackedPath;

                    $specialists = $this->mapSpecialists($surfaceClass);
                    foreach ($specialists['required'] as $req) {
                        if (!in_array($req, $requiredSpecialists, true)) {
                            $requiredSpecialists[] = $req;
                        }
                    }
                    foreach ($specialists['optional'] as $opt) {
                        if (!in_array($opt, $optionalSpecialists, true)) {
                            $optionalSpecialists[] = $opt;
                        }
                    }

                    // git diff --numstat never covers untracked files, so the count
                    // comes from the file itself. Reporting 0 here would make a new
                    // 400-line file look like a no-op to anything sizing blast radius.
                    $changes[] = [
                        'status' => 'A',
                        'path' => $untrackedPath,
                        'surface' => $surfaceClass,
                        'lines_added' => $this->countFileLines($projectRoot . '/' . $untrackedPath),
                        'lines_deleted' => 0,
                    ];
                }
            }
        }

        $allRecommended = array_values(array_unique(array_merge($requiredSpecialists, $optionalSpecialists)));

        return Envelope::ok(
            "Classified " . count($changes) . " changed files into " . count($surfaces) . " Drupal surfaces.",
            [
                'mode' => $mode,
                'total_changes' => count($changes),
                'surfaces' => $surfaces,
                'required_specialists' => $requiredSpecialists,
                'optional_specialists' => $optionalSpecialists,
                'recommended_specialists' => $allRecommended,
                'files' => $changes,
            ],
            ['returned' => count($changes), 'total' => count($changes), 'truncated' => false],
            ['tool' => 'classify_changeset']
        );
    }

    private function runGitCommand(array $args, string $cwd): array {
        $commandStr = implode(' ', array_map('escapeshellarg', array_merge(['git', '-C', $cwd], $args)));
        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = @proc_open($commandStr, $descriptors, $pipes, $cwd);
        if (!is_resource($process)) {
            return ['code' => -1, 'stdout' => '', 'stderr' => 'Failed to start git process', 'cmd' => $commandStr];
        }
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $code = proc_close($process);
        return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr, 'cmd' => $commandStr];
    }

    private function parseNumstat(string $stdout): array {
        $stats = [];
        $lines = explode("\n", trim($stdout));
        foreach ($lines as $line) {
            if (empty(trim($line))) continue;
            $parts = explode("\t", trim($line));
            if (count($parts) < 3) continue;
            // git emits "-" for binary files. Keep that as null rather than 0.
            $added = is_numeric($parts[0]) ? (int)$parts[0] : null;
            $deleted = is_numeric($parts[1]) ? (int)$parts[1] : null;
            $path = $parts[2];
            // Handle rename syntax in numstat if present: {old => new} or old => new
            if (str_contains($path, '=>')) {
                if (preg_match('/(?:\{.* => (.*)\}|.* => (.*))/', $path, $m)) {
                    $path = trim($m[1] ?? $m[2]);
                }
            }
            $stats[$path] = ['added' => $added, 'deleted' => $deleted];
        }
        return $stats;
    }

    /**
     * Line count for an untracked file, or null when it cannot be established.
     *
     * Returns null rather than 0 for anything unreadable, binary, or not a plain
     * file (a symlink to a directory reaches this method as a listed path).
     */
    private function countFileLines(string $absolutePath): ?int {
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            return null;
        }

        $handle = @fopen($absolutePath, 'rb');
        if ($handle === false) {
            return null;
        }

        try {
            // Same heuristic git uses: a NUL byte in the head means binary, and a
            // line count would be meaningless.
            $head = fread($handle, 8000);
            if ($head === false || str_contains($head, "\0")) {
                return null;
            }

            rewind($handle);
            $count = 0;
            while (fgets($handle) !== false) {
                $count++;
            }
            return $count;
        } finally {
            fclose($handle);
        }
    }

    private function classifyFile(string $path): string {
        if (preg_match('/config\/(sync|install)\/.*\.yml$/', $path)) return 'config';
        if (preg_match('/\.permissions\.yml$/', $path)) return 'permissions';
        if (preg_match('/\.libraries\.yml$/', $path)) return 'libraries';
        if (preg_match('/\.info\.yml$/', $path)) return 'extension_info';
        if (preg_match('/migrations\/.*\.yml$/', $path)) return 'migration';
        if (preg_match('/\.(html\.twig|component\.yml)$/', $path)) return 'twig_sdc';
        if (preg_match('/\.services\.yml$/', $path)) return 'service_def';
        if (preg_match('/\.routing\.yml$/', $path)) return 'routing';
        if (preg_match('/\.install$/', $path) || preg_match('/\.post_update\.php$/', $path)) return 'update_hooks';
        if (preg_match('/tests\/.*\.php$/', $path)) return 'test_suite';
        if (preg_match('/\.(js|jsx|ts|tsx)$/', $path)) return 'javascript';
        if (preg_match('/\.(css|scss|less)$/', $path)) return 'css_scss';
        if (preg_match('/\.php$/', $path) || preg_match('/\.module$/', $path) || preg_match('/\.theme$/', $path) || preg_match('/\.inc$/', $path)) return 'php_logic';

        return 'other';
    }

    private function mapSpecialists(string $surface): array {
        return match ($surface) {
            'config' => ['required' => ['config-deploy-gate'], 'optional' => []],
            'update_hooks' => ['required' => ['update-hook-safety'], 'optional' => []],
            'twig_sdc' => ['required' => ['render-path-debugger'], 'optional' => ['cacheability-access-auditor', 'a11y-frontend-twig']],
            'php_logic' => ['required' => ['entity-query-analyzer'], 'optional' => ['cacheability-access-auditor', 'query-performance-investigator', 'reference-blast-radius']],
            'permissions' => ['required' => ['cacheability-access-auditor'], 'optional' => []],
            'migration' => ['required' => [], 'optional' => ['query-performance-investigator']],
            'service_def', 'routing' => ['required' => [], 'optional' => ['cacheability-access-auditor']],
            default => ['required' => [], 'optional' => []],
        };
    }
}
