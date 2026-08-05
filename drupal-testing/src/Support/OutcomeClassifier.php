<?php

namespace DrupalMcp\Testing\Support;

class OutcomeClassifier {
    public static function classify(ProcessResult $result): string {
        if ($result->timedOut) {
            return 'TIMEOUT';
        }
        if ($result->signaled) {
            return 'PROCESS_CRASH';
        }
        if ($result->exitCode === 0) {
            return 'PASSED';
        }

        $output = strtolower($result->stdout . "\n" . $result->stderr);

        if (preg_match('/parse error|syntax error|compile error|cannot redeclare|class .* not found|undefined method/', $output)) {
            return 'COMPILE_ERROR';
        }

        if (preg_match('/bootstrap.*(?:failed|error)|drupal.*not bootstrapped|failed opening required|autoload.*not found/', $output)) {
            return 'BOOTSTRAP_ERROR';
        }

        if (preg_match('/command not found|no such file or directory|connection refused|could not connect|driver unavailable|environment.*(?:missing|unavailable)/', $output)) {
            return 'ENVIRONMENT_ERROR';
        }

        if ($result->exitCode === null || $result->exitCode >= 128) {
            return 'PROCESS_CRASH';
        }

        return 'ASSERTION_FAILED';
    }
}
