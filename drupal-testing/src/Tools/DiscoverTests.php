<?php

namespace DrupalMcp\Testing\Tools;

use DrupalMcp\Testing\Adapter\AdapterException;
use DrupalMcp\Testing\Adapter\TestingAdapter;
use DrupalMcp\Testing\Support\Envelope;
use Mcp\Server\RequestContext;

class DiscoverTests {
    public function __construct(private readonly TestingAdapter $adapter) {
    }

    public function execute(
        bool $include_contrib = false,
        bool $include_javascript = true,
        ?string $query = null,
        int $limit = 100,
        int $offset = 0,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);
        try {
            $tests = $this->adapter->discoverTests($include_contrib, $include_javascript, $query);
            $total = count($tests);
            $limit = min(max($limit, 1), 500);
            $offset = max($offset, 0);
            $page = array_slice($tests, $offset, $limit);
            return Envelope::ok(
                "Discovered $total test files.",
                $page,
                [
                    'returned' => count($page),
                    'total' => $total,
                    'truncated' => $offset + count($page) < $total,
                ],
                [
                    'tool' => 'discover_tests',
                    'execution' => 'filesystem',
                    'include_contrib' => $include_contrib,
                ]
            );
        } catch (AdapterException $e) {
            return Envelope::error(
                'ENV_NOT_READY',
                $e->getMessage(),
                'Check PROJECT_ROOT and DRUPAL_ROOT.',
                ['tool' => 'discover_tests']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'DISCOVERY_FAILED',
                $e->getMessage(),
                'Check filesystem permissions and test file syntax.',
                ['tool' => 'discover_tests']
            );
        }
    }
}
