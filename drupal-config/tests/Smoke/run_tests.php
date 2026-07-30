<?php

require_once __DIR__ . '/../../vendor/autoload.php';

use DrupalMcp\Config\Adapter\DrushAdapter;
use DrupalMcp\Config\Tools\InspectConfigObject;
use DrupalMcp\Config\Tools\TraceConfigDependencies;
use DrupalMcp\Config\Tools\FindConfigOwner;
use DrupalMcp\Config\Tools\AnalyzeConfigImpact;
use DrupalMcp\Config\Tools\InspectConfigSplitState;
use DrupalMcp\Config\Tools\InspectRecipeState;
use DrupalMcp\Config\Tools\SummarizeDeploymentRisk;
use DrupalMcp\Config\Tools\DebugStateSystem;
use DrupalMcp\Config\Tools\DiffActiveVsSync;
use DrupalMcp\Config\Tools\DetectConfigDrift;

// Prepend mock bin directory to PATH so our mock lando runs
$binDir = realpath(__DIR__ . '/../fixtures/bin');
putenv("PATH=" . $binDir . ":" . getenv("PATH"));

$projectRoot = realpath(__DIR__ . '/../fixtures');
echo "Running smoke tests against PROJECT_ROOT: $projectRoot\n\n";

try {
    $adapter = new DrushAdapter($projectRoot);
} catch (\Exception $e) {
    echo "[FAIL] Failed to construct DrushAdapter: " . $e->getMessage() . "\n";
    exit(1);
}

$tests = [
    'inspect_config_object' => function(DrushAdapter $adapter) {
        $tool = new InspectConfigObject($adapter);
        $res = $tool->execute('system.site', 'both');
        assertOk($res);
        assertEqual($res['data'][0]['active']['name'], 'system.site');
        assertEqual($res['data'][0]['sync']['name'], 'Mock Drupal Site (Sync)');
        return true;
    },
    'trace_config_dependencies' => function(DrushAdapter $adapter) {
        $tool = new TraceConfigDependencies($adapter);
        $res = $tool->execute('system.site');
        assertOk($res);
        assertContains($res['data'][0]['required_by'], 'user.settings');
        return true;
    },
    'find_config_owner' => function(DrushAdapter $adapter) {
        $tool = new FindConfigOwner($adapter);
        $res = $tool->execute('system.site');
        assertOk($res);
        assertEqual($res['data'][0]['owner_type'], 'unknown');
        return true;
    },
    'diff_active_vs_sync' => function(DrushAdapter $adapter) {
        $tool = new DiffActiveVsSync($adapter);
        $res = $tool->execute('system.site');
        assertOk($res);
        assertEqual($res['data'][0]['status'], 'changed');
        return true;
    },
    'detect_config_drift' => function(DrushAdapter $adapter) {
        $tool = new DetectConfigDrift($adapter);
        $res = $tool->execute();
        assertOk($res);
        return true;
    },
    'analyze_config_impact' => function(DrushAdapter $adapter) {
        $tool = new AnalyzeConfigImpact($adapter);
        $res = $tool->execute('system.site');
        assertOk($res);
        assertEqual($res['data'][0]['risk_level'], 'high');
        return true;
    },
    'inspect_config_split_state' => function(DrushAdapter $adapter) {
        $tool = new InspectConfigSplitState($adapter);
        $res = $tool->execute();
        assertOk($res);
        assertEqual($res['data'][0]['name'], 'dev');
        assertEqual($res['data'][0]['status'], true);
        return true;
    },
    'inspect_recipe_state' => function(DrushAdapter $adapter) {
        $tool = new InspectRecipeState($adapter);
        $res = $tool->execute('test_recipe');
        assertOk($res);
        assertEqual($res['data'][0]['recipe_name'], 'test_recipe');
        return true;
    },
    'summarize_deployment_risk' => function(DrushAdapter $adapter) {
        $tool = new SummarizeDeploymentRisk($adapter);
        $res = $tool->execute();
        assertOk($res);
        return true;
    },
    'debug_state_system' => function(DrushAdapter $adapter) {
        $tool = new DebugStateSystem($adapter);
        $res = $tool->execute(['system.cron_last'], 'system.');
        assertOk($res);
        assertEqual($res['data'][0]['system.cron_last'], 12345678);
        return true;
    }
];

/**
 * Failure-path tests: the site is up but Drupal will not bootstrap.
 *
 * Every tool must either fail loudly with DRUPAL_BOOTSTRAP_FAILED, or — where a
 * genuine partial answer exists from sync storage on disk — return ok:true with
 * meta.degraded set. What none of them may do is return ok:true with empty or
 * null data, which is indistinguishable from a legitimate "nothing found".
 */
$failurePathTests = [
    'detect_config_drift fails loudly' => function(DrushAdapter $adapter) {
        $res = (new DetectConfigDrift($adapter))->execute();
        assertBootstrapFailure($res);
        return true;
    },
    'summarize_deployment_risk fails loudly' => function(DrushAdapter $adapter) {
        // Regression guard: this used to return ok:true, handing a deploy gate a
        // green light while drift had in fact never been checked.
        $res = (new SummarizeDeploymentRisk($adapter))->execute();
        assertBootstrapFailure($res);
        return true;
    },
    'debug_state_system fails loudly' => function(DrushAdapter $adapter) {
        $res = (new DebugStateSystem($adapter))->execute(['system.cron_last']);
        assertBootstrapFailure($res);
        return true;
    },
    'inspect_config_split_state fails loudly' => function(DrushAdapter $adapter) {
        $res = (new InspectConfigSplitState($adapter))->execute();
        assertBootstrapFailure($res);
        return true;
    },
    'inspect_recipe_state fails loudly' => function(DrushAdapter $adapter) {
        $res = (new InspectRecipeState($adapter))->execute('test_recipe');
        assertBootstrapFailure($res);
        return true;
    },
    'find_config_owner fails loudly' => function(DrushAdapter $adapter) {
        $res = (new FindConfigOwner($adapter))->execute('system.site');
        assertBootstrapFailure($res);
        return true;
    },
    'inspect_config_object active-only fails loudly' => function(DrushAdapter $adapter) {
        $res = (new InspectConfigObject($adapter))->execute('system.site', 'active');
        assertBootstrapFailure($res);
        return true;
    },
    'inspect_config_object both degrades to sync' => function(DrushAdapter $adapter) {
        $res = (new InspectConfigObject($adapter))->execute('system.site', 'both');
        assertDegraded($res);
        assertEqual($res['data'][0]['active'], null);
        assertEqual($res['data'][0]['sync']['name'], 'Mock Drupal Site (Sync)');
        return true;
    },
    'diff_active_vs_sync degrades without claiming added' => function(DrushAdapter $adapter) {
        // Regression guard: an unreadable active storage used to be reported as
        // status 'added', i.e. "this config object is new".
        $res = (new DiffActiveVsSync($adapter))->execute('system.site');
        assertDegraded($res);
        assertEqual($res['data'][0]['status'], 'active_unavailable');
        assertEqual($res['data'][0]['risk_level'], 'unknown');
        return true;
    },
    'trace_config_dependencies degrades to sync' => function(DrushAdapter $adapter) {
        $res = (new TraceConfigDependencies($adapter))->execute('system.site');
        assertDegraded($res);
        assertEqual($res['data'][0]['method'], 'filesystem_fallback');
        assertContains($res['data'][0]['required_by'], 'user.settings');
        return true;
    },
    'analyze_config_impact propagates degradation' => function(DrushAdapter $adapter) {
        $res = (new AnalyzeConfigImpact($adapter))->execute('system.site');
        assertDegraded($res);
        return true;
    },
];

$passed = 0;
$failed = 0;

function runSuite(string $label, array $suite, DrushAdapter $adapter, int &$passed, int &$failed): void {
    echo $label . "\n";
    foreach ($suite as $name => $test) {
        try {
            echo "Running test '$name'... ";
            if ($test($adapter)) {
                echo "PASSED\n";
                $passed++;
            }
        } catch (\Exception $e) {
            echo "FAILED\n";
            echo "  Error: " . $e->getMessage() . "\n";
            $failed++;
        }
    }
    echo "\n";
}

runSuite('--- Happy path (Drupal bootstraps) ---', $tests, $adapter, $passed, $failed);

// Symfony Process builds the child environment as $_ENV + the subset of getenv()
// whose keys also exist in $_SERVER, so a putenv()-only variable never reaches the
// mock lando. All three have to be set.
setMockEnv('MOCK_DRUPAL_DOWN', '1');
runSuite('--- Failure path (Drupal will not bootstrap) ---', $failurePathTests, $adapter, $passed, $failed);
setMockEnv('MOCK_DRUPAL_DOWN', null);

echo "Summary: $passed passed, $failed failed.\n";
if ($failed > 0) {
    exit(1);
}
exit(0);

// Helper assertions
function assertOk(array $envelope) {
    if (!isset($envelope['ok']) || !$envelope['ok']) {
        throw new \Exception("Response is not OK: " . json_encode($envelope));
    }
}

function assertCount(array $arr, int $expected) {
    if (count($arr) !== $expected) {
        throw new \Exception("Expected count $expected, got " . count($arr));
    }
}

function assertEqual($actual, $expected) {
    if ($actual !== $expected) {
        throw new \Exception("Expected " . var_export($expected, true) . ", got " . var_export($actual, true));
    }
}

function assertContains(array $arr, $item) {
    if (!in_array($item, $arr)) {
        throw new \Exception("Expected array to contain " . var_export($item, true) . ", array: " . json_encode($arr));
    }
}

function setMockEnv(string $name, ?string $value): void {
    if ($value === null) {
        putenv($name);
        unset($_ENV[$name], $_SERVER[$name]);
        return;
    }
    putenv("$name=$value");
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}

function assertBootstrapFailure(array $envelope) {
    if (!empty($envelope['ok'])) {
        throw new \Exception("Expected ok:false on bootstrap failure, got ok:true: " . json_encode($envelope));
    }
    $code = $envelope['errors'][0]['code'] ?? null;
    if ($code !== 'DRUPAL_BOOTSTRAP_FAILED') {
        throw new \Exception("Expected DRUPAL_BOOTSTRAP_FAILED, got " . var_export($code, true));
    }
}

function assertDegraded(array $envelope) {
    assertOk($envelope);
    if (empty($envelope['meta']['degraded'])) {
        throw new \Exception("Expected meta.degraded to be set on a partial answer: " . json_encode($envelope));
    }
    if (empty($envelope['data'])) {
        throw new \Exception("A degraded answer must still carry data: " . json_encode($envelope));
    }
}
