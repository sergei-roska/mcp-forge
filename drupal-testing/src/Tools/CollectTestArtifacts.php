<?php

namespace DrupalMcp\Testing\Tools;

use DrupalMcp\Testing\Adapter\TestingAdapter;
use DrupalMcp\Testing\Support\Envelope;
use Mcp\Server\RequestContext;

class CollectTestArtifacts {
    public function __construct(private readonly TestingAdapter $adapter) {
    }

    public function execute(
        string $test_run_id,
        bool $include_contents = false,
        int $max_chars = 20000,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);
        try {
            $manifest = $this->adapter->collectArtifacts($test_run_id, $include_contents, $max_chars);
            $names = array_column($manifest['artifacts'], 'name');
            $sources = [
                'phpunit_xml' => in_array('junit.xml', $names, true) ? 'available' : 'unavailable',
                'stdout_stderr' => array_intersect(['stdout.log', 'stderr.log'], $names) !== [] ? 'available' : 'unavailable',
                'selected_scope_manifest' => in_array('selected-scope.json', $names, true) ? 'available' : 'unavailable',
                'quality_reports' => in_array('quality-report.json', $names, true) ? 'available' : 'unavailable',
                'watchdog_before_teardown' => 'unavailable',
                'browser_screenshots_or_traces' => 'unavailable',
                'sql_logs' => 'unavailable',
            ];
            $manifest['artifact_sources'] = $sources;
            $manifest['unavailable_sources'] = array_keys(array_filter(
                $sources,
                static fn(string $status): bool => $status === 'unavailable'
            ));

            return Envelope::ok(
                'Collected artifact manifest for ' . $test_run_id . '.',
                [$manifest],
                ['returned' => 1, 'total' => 1],
                ['tool' => 'collect_test_artifacts', 'execution' => 'filesystem', 'test_run_id' => $test_run_id],
                $manifest['unavailable_sources'] === []
                    ? []
                    : ['Some optional artifact sources were not produced by this run.']
            );
        } catch (\InvalidArgumentException $e) {
            return Envelope::error(
                'UNKNOWN_TEST_RUN',
                $e->getMessage(),
                'Pass a test_run_id returned by run_test or run_quality_checks.',
                ['tool' => 'collect_test_artifacts']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'ARTIFACT_COLLECTION_FAILED',
                $e->getMessage(),
                'Check artifact retention and directory permissions.',
                ['tool' => 'collect_test_artifacts']
            );
        }
    }
}
