<?php

require_once __DIR__ . '/../vendor/autoload.php';

use DrupalMcp\Testing\Adapter\TestingAdapter;
use DrupalMcp\Testing\Support\ArtifactStore;
use DrupalMcp\Testing\Support\OutcomeClassifier;
use DrupalMcp\Testing\Support\ProcessResult;
use DrupalMcp\Testing\Support\Redactor;
use DrupalMcp\Testing\Support\SafetyGuard;
use DrupalMcp\Testing\Tools\CollectTestArtifacts;
use DrupalMcp\Testing\Tools\DiscoverTests;
use DrupalMcp\Testing\Tools\InspectTestEnvironment;
use DrupalMcp\Testing\Tools\RunQualityChecks;
use DrupalMcp\Testing\Tools\RunTest;
use DrupalMcp\Testing\Tools\ScaffoldTestFixtures;
use DrupalMcp\Testing\Tools\ScaffoldTestSkeleton;
use DrupalMcp\Testing\Tools\SelectTestsForChangeset;

$fixture = realpath(__DIR__ . '/fixtures/drupal');
$artifacts = $fixture . '/tests/artifacts';
$adapter = new TestingAdapter($fixture, $fixture . '/web', $artifacts);
$failures = [];

function check(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function runSmoke(string $name, callable $test, array &$failures): void {
    echo "Running $name ... ";
    try {
        $test();
        echo "PASS\n";
    } catch (Throwable $e) {
        $failures[] = "$name: " . $e->getMessage();
        echo "FAIL\n";
    }
}

runSmoke('inspect_test_environment', function () use ($adapter, $fixture): void {
    $response = (new InspectTestEnvironment($adapter))->execute();
    check($response['ok'] === true, 'Inspection failed.');
    $capabilities = $response['data'][0]['capabilities'];
    check($capabilities['unit']['available'] === true, 'Unit capability should be available.');
    check(isset($capabilities['kernel']['status']), 'Kernel capability status is missing.');

    $readOnlyPath = $fixture . '/tests/inspect-must-not-create-' . bin2hex(random_bytes(4));
    $readOnlyAdapter = new TestingAdapter($fixture, $fixture . '/web', $readOnlyPath);
    $readOnlyResponse = (new InspectTestEnvironment($readOnlyAdapter))->execute(false);
    check($readOnlyResponse['ok'] === true, 'Read-only inspection failed.');
    check(!is_dir($readOnlyPath), 'Inspection created the artifact directory.');
}, $failures);

runSmoke('discover_tests', function () use ($adapter): void {
    $response = (new DiscoverTests($adapter))->execute();
    check($response['ok'] === true, 'Discovery failed.');
    check(count($response['data']) === 1, 'Expected one discovered test.');
    check($response['data'][0]['module'] === 'example', 'Module association was not discovered.');
    check($response['data'][0]['test_level'] === 'Unit', 'Unit level was not discovered.');
}, $failures);

runSmoke('select_tests_for_changeset', function () use ($adapter): void {
    $response = (new SelectTestsForChangeset($adapter))->execute([
        [
            'path' => 'web/modules/custom/example/src/ExampleService.php',
            'module' => 'example',
            'surfaces' => ['service'],
            'symbols' => ['Drupal\\example\\ExampleService'],
        ],
    ]);
    check($response['ok'] === true, 'Selection failed.');
    check(count($response['data'][0]['selected_tests']) === 1, 'Expected one selected test.');
    check($response['data'][0]['selected_tests'][0]['confidence'] === 'high', 'Expected explicit high-confidence match.');
}, $failures);

runSmoke('scaffold_test_skeleton', function () use ($adapter): void {
    $response = (new ScaffoldTestSkeleton($adapter))->execute(
        'PSP-123-AC-01',
        1,
        'ticket body',
        'The service returns the expected value.',
        'unit',
        'example'
    );
    check($response['ok'] === true, 'Skeleton generation failed.');
    check($response['data'][0]['write_requested'] === false, 'Dry-run must be the default.');
    check(str_contains($response['data'][0]['proposed_content'], 'markTestIncomplete'), 'Skeleton content is missing.');
}, $failures);

runSmoke('scaffold_test_fixtures', function () use ($adapter): void {
    $response = (new ScaffoldTestFixtures($adapter))->execute(
        'PSP-123-FR-01',
        1,
        'node',
        'article',
        [
            'entity_class' => '\\Drupal\\node\\Entity\\Node',
            'fields' => [
                'title' => ['required' => true],
                'status' => ['required' => false, 'default_value' => 1],
            ],
        ],
        ['title' => 'Fixture title']
    );
    check($response['ok'] === true, 'Fixture generation failed.');
    check($response['data'][0]['live_content_created'] === false, 'Fixture tool must not create live content.');
    check($response['data'][0]['unresolved_dependencies'] === [], 'Fixture should be fully resolved.');
}, $failures);

$testRunId = null;
runSmoke('run_test', function () use ($adapter, &$testRunId): void {
    $response = (new RunTest($adapter))->execute(
        'unit',
        'web/modules/custom/example/tests/src/Unit/ExampleServiceTest.php',
        timeout_seconds: 10,
        validation_run_id: 'validation-fixture'
    );
    check($response['ok'] === true, 'Test execution tool failed.');
    check($response['data'][0]['execution_outcome'] === 'PASSED', 'Fixture runner should pass.');
    $testRunId = $response['data'][0]['test_run_id'];
    check(is_string($testRunId) && $testRunId !== '', 'test_run_id is missing.');
}, $failures);

runSmoke('collect_test_artifacts', function () use ($adapter, &$testRunId): void {
    check(is_string($testRunId), 'No run ID from run_test.');
    $response = (new CollectTestArtifacts($adapter))->execute($testRunId, true, 5000);
    check($response['ok'] === true, 'Artifact collection failed.');
    $names = array_column($response['data'][0]['artifacts'], 'name');
    check(in_array('junit.xml', $names, true), 'JUnit artifact is missing.');
    check(in_array('metadata.json', $names, true), 'Metadata artifact is missing.');
}, $failures);

runSmoke('run_quality_checks', function () use ($adapter): void {
    $response = (new RunQualityChecks($adapter))->execute(
        ['composer_validate'],
        changed_paths: ['composer.json'],
        timeout_seconds: 30,
        validation_run_id: 'validation-quality-fixture'
    );
    check($response['ok'] === true, 'Quality execution tool failed.');
    check(is_string($response['data'][0]['test_run_id']), 'Quality test_run_id is missing.');
    check(count($response['data'][0]['checks']) === 1, 'Expected one quality result.');
}, $failures);

runSmoke('run_quality_checks_invalid_allowlist', function () use ($adapter): void {
    $response = (new RunQualityChecks($adapter))->execute(['phpcbf']);
    check($response['ok'] === false, 'Autofix command must be rejected.');
    check($response['errors'][0]['code'] === 'INVALID_QUALITY_REQUEST', 'Unexpected error code.');
}, $failures);

runSmoke('outcome_classifier', function (): void {
    $assertion = new ProcessResult(['phpunit'], 1, 'There was 1 failure', '', 10, false, false);
    $compile = new ProcessResult(['phpunit'], 1, 'PHP Parse error: syntax error', '', 10, false, false);
    $timeout = new ProcessResult(['phpunit'], null, '', '', 1000, true, false);
    check(OutcomeClassifier::classify($assertion) === 'ASSERTION_FAILED', 'Assertion failure was misclassified.');
    check(OutcomeClassifier::classify($compile) === 'COMPILE_ERROR', 'Compile failure was misclassified.');
    check(OutcomeClassifier::classify($timeout) === 'TIMEOUT', 'Timeout was misclassified.');
}, $failures);

runSmoke('redaction', function (): void {
    $redacted = Redactor::text('password=secret token=abc https://user:pass@example.test');
    check(!str_contains($redacted, 'secret'), 'Password was not redacted.');
    check(!str_contains($redacted, 'token=abc'), 'Token was not redacted.');
    check(!str_contains($redacted, ':pass@'), 'URL password was not redacted.');
}, $failures);

runSmoke('artifact_path_guard', function () use ($artifacts): void {
    $store = new ArtifactStore($artifacts);
    try {
        $store->collect('../escape', false, 0);
        throw new RuntimeException('Traversal test did not fail.');
    } catch (InvalidArgumentException) {
    }
}, $failures);

runSmoke('workspace_path_guard', function () use ($fixture): void {
    try {
        SafetyGuard::resolveWritablePath($fixture, '/tmp/../escape.php', ['php']);
        throw new RuntimeException('Absolute traversal path did not fail.');
    } catch (InvalidArgumentException) {
    }
}, $failures);

if ($failures !== []) {
    echo "\nFAILURES:\n" . implode("\n", $failures) . "\n";
    exit(1);
}

echo "\nALL DRUPAL-TESTING SMOKE TESTS PASSED.\n";
