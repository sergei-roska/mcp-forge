---
name: dev-testcode
description: Accelerate feature creation using Test-Driven Development (TDD) and scaffolding while preserving requirement traceability, selecting test levels, and validating Red/Green execution states. Use when creating tests, writing feature code with TDD, scaffolding test skeletons or entity fixtures, and running unit, kernel, or functional tests.
---


# Developer TDD & Scaffolding (dev-testcode)

Drive development with strict Test-Driven Development (TDD) based on persistent requirement definitions.

Load [`../_shared/mcp-lane-preflight.md`](../_shared/mcp-lane-preflight.md) first when runtime state or testing capability check is needed.

## Guardrails

- Require stable requirement IDs, revisions, provenance, and actor expectations from `specs/<TICKET-ID>.requirements.yml` if present. If `specs/<TICKET-ID>.requirements.yml` is absent, mark requirement state as `BLOCKED`, naming the missing artifact and stating that requirement authoring is expected to produce it.
- Do not label execution failure as VALID_RED without verifying it against the expected failure contract of the requirement. Compilation errors, bootstrap failures, timeout, crash, or unrelated assertion failures are INVALID_RED.
- Never pass a requirement when required test or runtime capability is missing; mark as BLOCKED with missing capability details.
- Test DB mutation must be limited strictly to disposable simpletest namespaces. Never target non-disposable or production databases.
- Workspace code/test file creation requires explicit dry-run review before writing unless explicitly approved.

## Workflow

### 1. Load Requirement Ledger & Capabilities

1. Check for `specs/<TICKET-ID>.requirements.yml`. If present, load it to retrieve requirement IDs (`<TICKET-ID>-AC-XX`), revisions, sources, actor expectations, and target behaviors. If absent, return `BLOCKED`, naming missing artifact `specs/<TICKET-ID>.requirements.yml` and identifying requirement authoring as the expected producer.
2. Resolve runtime lane via shared reference `mcp-lane-preflight.md` if runtime probes are required.
3. Inspect testing capabilities using `drupal-testing:inspect_test_environment` for unit, kernel, functional, functional_javascript, and javascript runners.

### 2. Changeset Classification & Test Selection

1. Call `drupal-static:classify_changeset` to classify intended/current changes into Drupal surfaces.
2. Select the minimal sufficient test level (Unit > Kernel > Functional > FunctionalJavascript) for each target requirement using `drupal-testing:select_tests_for_changeset`.

### 3. Fixture & Test Skeleton Scaffolding

1. Call `drupal-testing:scaffold_test_fixtures` using entity/bundle metadata from `drupal-content` when account or entity fixtures are needed.
2. Call `drupal-testing:scaffold_test_skeleton` with target AC/FR inputs to generate proposed test code.
3. Review dependencies and scaffold outputs, then write approved test files to workspace.

### 4. Establish Meaningful Red Phase

1. Execute the target test via `drupal-testing:run_test`.
2. Compare technical execution outcome (PASSED, ASSERTION_FAILED, COMPILE_ERROR, BOOTSTRAP_ERROR, ENVIRONMENT_ERROR, TIMEOUT, PROCESS_CRASH) against expected behavior.
3. Set TDD verdict to `VALID_RED` only when assertion failure matches the missing behavior described in requirement ledger.
4. If outcome is COMPILE_ERROR, BOOTSTRAP_ERROR, ENVIRONMENT_ERROR, or unrelated ASSERTION_FAILED, set verdict to `INVALID_RED` and resolve root cause before proceeding.

### 5. Implementation & Green Phase

1. Implement feature code (PHP logic, Twig, SDC, SCSS, routing, services, config).
2. Rerun target test via `drupal-testing:run_test` until execution outcome is `PASSED` (`GREEN`).

### 6. Regression & Quality Verification

1. Re-classify changeset with `drupal-static:classify_changeset` to detect scope drift.
2. Select and run regression test suite for affected surfaces and references.
3. Run read-only checks via `drupal-testing:run_quality_checks` (PHPCS, PHPStan, Twig CS, ESLint, Stylelint).
4. Record test run IDs, execution outcomes, quality findings, and explicit risk warnings for any affected surface without test coverage.

## Report Format

Return Markdown report containing:

- Validation run ID and test run IDs
- Requirement Traceability Table (Requirement ID, Revision, Test Level, Expected Failure, Red Verdict, Green Verdict)
- Test Scaffolding and File Changes
- Quality Analysis Findings
- Explicit Coverage Gaps & Residual Risks
