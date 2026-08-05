<?php

namespace DrupalMcp\Testing\Tools;

use DrupalMcp\Testing\Adapter\AdapterException;
use DrupalMcp\Testing\Adapter\TestingAdapter;
use DrupalMcp\Testing\Support\Envelope;
use Mcp\Server\RequestContext;

class RunTest {
    public function __construct(private readonly TestingAdapter $adapter) {
    }

    public function execute(
        string $test_level,
        string $selector,
        ?string $filter = null,
        ?string $group = null,
        int $timeout_seconds = 120,
        ?string $validation_run_id = null,
        ?int $random_seed = null,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);
        try {
            $result = $this->adapter->executeTest(
                $test_level,
                $selector,
                $filter,
                $group,
                $timeout_seconds,
                $validation_run_id,
                $random_seed
            );
            return Envelope::ok(
                'Test execution completed with outcome ' . $result['execution_outcome'] . '.',
                [$result],
                ['returned' => 1, 'total' => 1],
                [
                    'tool' => 'run_test',
                    'execution' => 'allowlisted_process',
                    'test_run_id' => $result['test_run_id'],
                ]
            );
        } catch (AdapterException $e) {
            return Envelope::error(
                'TEST_CAPABILITY_UNAVAILABLE',
                $e->getMessage(),
                'Call inspect_test_environment and resolve the reported prerequisite.',
                ['tool' => 'run_test']
            );
        } catch (\InvalidArgumentException $e) {
            return Envelope::error(
                'INVALID_TEST_TARGET',
                $e->getMessage(),
                'Use a supported test level and a selector inside the project root.',
                ['tool' => 'run_test']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'TEST_EXECUTION_FAILED',
                $e->getMessage(),
                'Inspect runner configuration and artifact directory permissions.',
                ['tool' => 'run_test']
            );
        }
    }
}
