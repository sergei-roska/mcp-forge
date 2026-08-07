<?php

namespace DrupalMcp\Static\Tools;

use DrupalMcp\Static\Adapter\FileAdapter;
use DrupalMcp\Static\Support\Envelope;
use Mcp\Attribute\Schema;
use Mcp\Server\RequestContext;

/**
 * Traces static code references across PHP symbols, service IDs, routes, config keys, and templates.
 */
class TraceCodeReferences {
    private FileAdapter $adapter;

    public function __construct(FileAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Target symbol name (e.g. class name, service ID, route name, or config key)")]
        string $symbol,
        #[Schema(description: "Type of symbol: 'php_symbol', 'service', 'route', 'config', 'template', or 'auto'")]
        ?string $symbol_type = 'auto',
        #[Schema(description: "Maximum reference edges to return")]
        ?int $limit = 50,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);
        $projectRoot = $this->adapter->getProjectRoot();

        $limit = $limit ?? 50;
        $symbol_type = $symbol_type ?? 'auto';

        if (empty(trim($symbol))) {
            return Envelope::error(
                'INVALID_ARGUMENT',
                'Symbol query cannot be empty.',
                'Provide a non-empty symbol string to search for.',
                ['tool' => 'trace_code_references']
            );
        }

        $allReferences = $this->searchReferences($projectRoot, $symbol, $symbol_type);

        $totalCount = count($allReferences);
        $returnedEdges = array_slice($allReferences, 0, $limit);
        $truncated = $totalCount > count($returnedEdges);

        return Envelope::ok(
            "Found " . count($returnedEdges) . " reference edges for symbol '{$symbol}' (total {$totalCount}).",
            [
                'symbol' => $symbol,
                'symbol_type' => $symbol_type,
                'total_references' => $totalCount,
                'edges' => $returnedEdges,
            ],
            ['returned' => count($returnedEdges), 'total' => $totalCount, 'truncated' => $truncated],
            ['tool' => 'trace_code_references']
        );
    }

    private function searchReferences(string $projectRoot, string $symbol, string $symbolType): array {
        // Build rg command if available
        $rgArgs = ['rg', '--no-config', '--line-number', '--no-heading', '--color=never', '-F'];

        $globs = match ($symbolType) {
            'php_symbol' => ['*.php', '*.module', '*.theme', '*.inc'],
            'service' => ['*.services.yml', '*.php', '*.module', '*.theme'],
            'route' => ['*.routing.yml', '*.php', '*.module', '*.theme', '*.twig'],
            'config' => ['*.yml', '*.php', '*.module'],
            'template' => ['*.twig', '*.yml', '*.php'],
            default => [],
        };

        foreach ($globs as $glob) {
            $rgArgs[] = '-g';
            $rgArgs[] = $glob;
        }

        // Exclude standard noise directories
        $excludes = ['vendor', 'node_modules', 'core', '.git', 'sites/default/files'];
        foreach ($excludes as $ex) {
            $rgArgs[] = '-g';
            $rgArgs[] = "!{$ex}";
        }

        $rgArgs[] = $symbol;
        $rgArgs[] = $projectRoot;

        $cmdStr = implode(' ', array_map('escapeshellarg', $rgArgs));
        $output = @shell_exec($cmdStr);

        if ($output === null || empty(trim($output))) {
            // Fallback to grep
            $grepIncludes = match ($symbolType) {
                'php_symbol' => "--include='*.php' --include='*.module' --include='*.theme' --include='*.inc'",
                'service' => "--include='*.yml' --include='*.php' --include='*.module' --include='*.theme'",
                'route' => "--include='*.yml' --include='*.php' --include='*.module' --include='*.theme' --include='*.twig'",
                'config' => "--include='*.yml' --include='*.php' --include='*.module'",
                'template' => "--include='*.twig' --include='*.yml' --include='*.php'",
                default => "",
            };
            $grepCmd = "grep -rn --exclude-dir=.git --exclude-dir=vendor --exclude-dir=node_modules --exclude-dir=core --exclude-dir=files {$grepIncludes} " . escapeshellarg($symbol) . " " . escapeshellarg($projectRoot);
            $output = @shell_exec($grepCmd);
        }

        $references = [];
        if (!empty($output)) {
            $lines = explode("\n", trim($output));
            foreach ($lines as $line) {
                if (empty(trim($line))) continue;

                $parts = explode(':', $line, 3);
                if (count($parts) < 3) continue;

                $file = str_replace($projectRoot . '/', '', $parts[0]);
                $lineNum = (int)$parts[1];
                $snippet = trim($parts[2]);

                $confidence = $this->deriveConfidence($file, $snippet);

                $references[] = [
                    'file' => $file,
                    'line' => $lineNum,
                    'snippet' => $snippet,
                    'confidence' => $confidence,
                ];
            }
        }

        return $references;
    }

    private function deriveConfidence(string $file, string $snippet): string {
        $trimmed = trim($snippet);
        if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*') || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '<!--')) {
            return 'low';
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (in_array($ext, ['md', 'txt', 'rst', 'doc'], true)) {
            return 'medium';
        }
        return 'high';
    }
}
