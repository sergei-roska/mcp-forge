<?php

namespace DrupalMcp\Ops\Tools;

use DrupalMcp\Ops\Adapter\DrushAdapter;
use DrupalMcp\Ops\Support\Envelope;
use Mcp\Attribute\Schema;
use Mcp\Server\RequestContext;

/**
 * Inspects non-bootstrap runtime log sources via container/environment adapter (Lando, DDEV, Docker, CLI).
 */
class InspectRuntimeLogs {
    private DrushAdapter $adapter;

    public function __construct(DrushAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Log source to inspect (webserver, php_fpm, cli_php, database, or auto)")]
        ?string $source = 'auto',
        #[Schema(description: "Maximum lines to read from the log end")]
        ?int $limit = 100,
        #[Schema(description: "Filter substring matched against log lines")]
        ?string $query = null,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);

        $limit = $limit ?? 100;
        $source = $source ?? 'auto';

        try {
            $lines = $this->adapter->getLogs($source, $limit, $query);

            if (empty($lines)) {
                return Envelope::error(
                    'LOG_SOURCE_UNAVAILABLE',
                    "Runtime log source '{$source}' yielded no accessible log output.",
                    "Verify container state (e.g. lando start / ddev start) or log configuration.",
                    ['source' => $source]
                );
            }

            $items = array_map(fn($index, $line) => [
                'line_number' => $index + 1,
                'content' => $line,
            ], array_keys($lines), $lines);

            return Envelope::ok(
                "Retrieved " . count($items) . " log entries via Drush environment adapter.",
                $items,
                ['returned' => count($items), 'total' => count($items), 'source' => $source],
                ['tool' => 'inspect_runtime_logs']
            );
        } catch (\Exception $e) {
            return Envelope::error(
                'LOG_FETCH_ERROR',
                "Failed to fetch runtime logs: " . $e->getMessage(),
                "Check environment adapter connection.",
                ['source' => $source]
            );
        }
    }
}
