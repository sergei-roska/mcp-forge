<?php

namespace DrupalMcp\Testing\Tools;

use DrupalMcp\Testing\Adapter\AdapterException;
use DrupalMcp\Testing\Adapter\TestingAdapter;
use DrupalMcp\Testing\Support\Envelope;
use Mcp\Server\RequestContext;

class RunQualityChecks {
    public function __construct(private readonly TestingAdapter $adapter) {
    }

    public function execute(
        array $checks = [],
        array $paths = [],
        array $changed_paths = [],
        int $timeout_seconds = 180,
        ?string $validation_run_id = null,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);
        try {
            $result = $this->adapter->executeQualityChecks(
                $checks,
                $paths,
                $changed_paths,
                $timeout_seconds,
                $validation_run_id
            );
            $warnings = [];
            foreach ($result['checks'] as $check) {
                if (($check['status'] ?? '') === 'UNAVAILABLE') {
                    $warnings[] = $check['check'] . ' is unavailable: ' . $check['reason'];
                }
                if (($check['scope_verified'] ?? true) === false) {
                    $warnings[] = $check['check'] . ' finding scope is unverified.';
                }
            }
            return Envelope::ok(
                'Quality checks completed with outcome ' . $result['execution_outcome'] . '.',
                [$result],
                ['returned' => 1, 'total' => 1],
                [
                    'tool' => 'run_quality_checks',
                    'execution' => 'allowlisted_process',
                    'test_run_id' => $result['test_run_id'],
                ],
                array_values(array_unique($warnings))
            );
        } catch (AdapterException $e) {
            return Envelope::error(
                'ENV_NOT_READY',
                $e->getMessage(),
                'Call inspect_test_environment before running quality checks.',
                ['tool' => 'run_quality_checks']
            );
        } catch (\InvalidArgumentException $e) {
            return Envelope::error(
                'INVALID_QUALITY_REQUEST',
                $e->getMessage(),
                'Use only supported check names and project-relative paths.',
                ['tool' => 'run_quality_checks']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'QUALITY_EXECUTION_FAILED',
                $e->getMessage(),
                'Inspect quality tool configuration and artifact permissions.',
                ['tool' => 'run_quality_checks']
            );
        }
    }
}
