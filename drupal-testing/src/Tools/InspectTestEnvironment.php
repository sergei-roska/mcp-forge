<?php

namespace DrupalMcp\Testing\Tools;

use DrupalMcp\Testing\Adapter\AdapterException;
use DrupalMcp\Testing\Adapter\TestingAdapter;
use DrupalMcp\Testing\Support\Envelope;
use Mcp\Server\RequestContext;

class InspectTestEnvironment {
    public function __construct(private readonly TestingAdapter $adapter) {
    }

    public function execute(
        bool $include_quality_analyzers = true,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);
        try {
            $environment = $this->adapter->inspectEnvironment($include_quality_analyzers);
            $available = count(array_filter(
                $environment['capabilities'],
                static fn(array $capability): bool => $capability['available']
            ));
            return Envelope::ok(
                "$available of 5 test capabilities are available.",
                [$environment],
                ['returned' => 1, 'total' => 1],
                ['tool' => 'inspect_test_environment', 'execution' => 'filesystem']
            );
        } catch (AdapterException $e) {
            return Envelope::error(
                'ENV_NOT_READY',
                $e->getMessage(),
                'Open the MCP client in a Drupal project or configure PROJECT_ROOT.',
                ['tool' => 'inspect_test_environment']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'INSPECTION_FAILED',
                $e->getMessage(),
                'Check project paths and testing environment configuration.',
                ['tool' => 'inspect_test_environment']
            );
        }
    }
}
