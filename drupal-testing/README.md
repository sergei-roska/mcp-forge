# Drupal Testing MCP Server (drupal-testing)

MCP server for Drupal test capability inspection, test discovery and selection, bounded test scaffolding, allowlisted execution, read-only quality checks, and normalized artifact collection.

The server does not decide whether a failing assertion is an expected TDD Red. It reports only technical execution outcomes. Requirement-level verdicts remain the responsibility of the calling skill.

## Requirements

- PHP 8.1 or newer.
- A Drupal project with Composer autoloading.
- PHPUnit for PHP tests.
- Optional Vitest or Jest for JavaScript tests.
- Optional project quality tools such as PHPCS, PHPStan, Drupal Check, Rector, Twig CS, ESLint, and Stylelint.

Lando, DDEV, and local execution are detected automatically.

## Tools

| Tool | Purpose |
|---|---|
| inspect_test_environment | Reports independent Unit, Kernel, Functional, FunctionalJavascript, JavaScript, and quality analyzer capabilities. |
| discover_tests | Discovers PHPUnit and JS tests with levels, methods, groups, modules, and explicit source associations. |
| select_tests_for_changeset | Selects focused and module fallback tests from normalized changes and supported reference edges. |
| scaffold_test_skeleton | Generates ledger-backed PHP or JS test skeletons. Default mode does not write files. |
| scaffold_test_fixtures | Generates entity and account fixture code from drupal-content evidence without creating live content. |
| run_test | Runs one allowlisted test target and returns a normalized outcome plus test_run_id. |
| run_quality_checks | Runs configured read-only analyzers and never invokes autofix. |
| collect_test_artifacts | Returns the bounded artifact manifest for one test_run_id. |

## Execution outcomes

run_test and run_quality_checks use these technical outcomes:

- PASSED
- ASSERTION_FAILED
- COMPILE_ERROR
- BOOTSTRAP_ERROR
- ENVIRONMENT_ERROR
- TIMEOUT
- PROCESS_CRASH

The runner does not emit VALID_RED, INVALID_RED, GREEN, or requirement-level PASS/FAIL verdicts.

## Safety model

Commands are built as argument arrays and are never passed through a shell. Callers select from known runners and quality check identifiers rather than supplying raw commands.

Kernel, Functional, and FunctionalJavascript execution requires an approved SIMPLETEST_DB. A database is accepted when either:

- its SHA-256 URL fingerprint is listed in DRUPAL_TESTING_ALLOWED_DB_FINGERPRINTS; or
- it uses a recognized local host, has a test-scoped database name, and contains no production/shared marker; or
- it is local, contains no dangerous marker, and DRUPAL_TESTING_ALLOW_LOCAL_TEST_DB=1 is explicitly set.

Functional execution also requires a local or allowlisted SIMPLETEST_BASE_URL. Production-looking database targets are rejected.

Scaffolding is dry-run by default. A file is written only when write=true, only inside the project root, and only with an allowed test extension. Existing files require overwrite=true.

Secrets, credentials, tokens, cookies, and password-bearing URLs are redacted from returned output and persisted artifacts.

## Configuration

| Variable | Default | Description |
|---|---|---|
| PROJECT_ROOT | Auto-detected | Drupal project root fallback. |
| DRUPAL_ROOT | Auto-detected | Drupal document root fallback. |
| DRUPAL_TESTING_ARTIFACTS_DIR | project/.mcp-artifacts/drupal-testing | Root for per-run artifact directories. |
| DRUPAL_TESTING_MAX_ARTIFACT_BYTES | 1048576 | Maximum persisted bytes per artifact. |
| DRUPAL_TESTING_RETENTION_DAYS | 7 | Declared retention policy recorded in manifests. |
| DRUPAL_TESTING_QUALITY_CHECKS | composer_validate | Comma-separated default checks when none are requested. |
| DRUPAL_TESTING_ALLOWED_DB_FINGERPRINTS | Empty | Comma-separated SHA-256 fingerprints for approved test DB URLs. |
| DRUPAL_TESTING_ALLOW_LOCAL_TEST_DB | 0 | Explicitly allow a non-production local DB whose name is not test-scoped. |
| DRUPAL_TESTING_ALLOWED_BASE_HOSTS | Empty | Comma-separated non-production hosts approved for functional tests. |

Standard Drupal test variables such as SIMPLETEST_DB, SIMPLETEST_BASE_URL, MINK_DRIVER_ARGS_WEBDRIVER, and WEBDRIVER_URL are inspected but never returned with credentials.

## Installation

Local project installation:

~~~bash
composer require --dev drupal-mcp/testing
~~~

MCP client registration:

~~~json
{
  "mcpServers": {
    "drupal-testing": {
      "command": "/absolute/path/to/project/vendor/bin/drupal-mcp-testing",
      "env": {
        "DRUPAL_TESTING_ARTIFACTS_DIR": "/absolute/path/to/project/.mcp-artifacts/drupal-testing"
      }
    }
  }
}
~~~

For workspace development:

~~~bash
composer install -d drupal-testing
php drupal-testing/tests/run_smoke_tests.php
~~~

The smoke test uses a fixture runner and does not require a live Drupal database or browser.
