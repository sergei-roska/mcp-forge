---
name: dev-validatecode
description: Pre-PR self-check and Code-Level QA orchestrator. Evaluates requirements, changeset classification, regression test runs, static quality rules, browser baseline comparisons, and specialized surface sub-audits to generate an aggregate evidence gate. Use when running pre-PR checks, validating code quality, building requirement traceability matrices, or executing code-level QA gates.
---


# Code QA & Evidence Gate (dev-validatecode)

Orchestrate pre-PR validation, code quality checks, and requirement traceability gates across all changed surfaces.

Load [`../_shared/mcp-lane-preflight.md`](../_shared/mcp-lane-preflight.md) first to resolve runtime lane and test capabilities.

## Guardrails

- Own the requirement ledger and aggregate verdict. Never promote `BLOCKED`, `DEGRADED`, or `NOT_RUN` status to `PASS`.
- Apply strict aggregate verdict precedence: `FAIL` > `BLOCKED` > `PASS`. Any single requirement failure fails the gate.
- Enforce explicit changeset boundaries. Any changed file outside spec-approved scope or in do-not-touch lists blocks the gate.
- Specialist skills (`config-deploy-gate`, `update-hook-safety`, etc.) must execute in isolated subagent child contexts with target changeset slices.
- Capture-only visual screenshots without machine comparison (`compare_screenshot_baseline`) or DOM assertion evidence are marked for manual review and cannot independently yield `PASS`.
- Missing required runtime rungs, test capabilities, or unconfigured browser actors must record explicit blockers (`DRIVER_UNAVAILABLE`, `ENVIRONMENT_NOT_ALLOWLISTED`, `ACCOUNT_NOT_CONFIGURED`), never silent passes.

## Workflow

### 1. Load Requirement Ledger & Context

1. Check for `specs/<TICKET-ID>.requirements.yml`. If present, load persistent requirement ledger (stable IDs, revisions, provenance, actors, expected behaviors). If absent, set requirement gate status to `BLOCKED`, naming missing artifact `specs/<TICKET-ID>.requirements.yml` and the requirement authoring producer. Apply precedence `FAIL` > `BLOCKED` > `PASS`.
2. Generate or load `validation_run_id`.
3. Resolve runtime rungs and run `drupal-testing:inspect_test_environment`. Persist run context to `qa/runs/<validation-run-id>/preflight.json`.

### 2. Changeset Classification & Scope Guard

1. Call `drupal-static:classify_changeset` for specified Git mode/range (`staged`, `worktree`, or commit range).
2. Compare classified surfaces against spec allowed and do-not-touch scope. Block gate if unapproved files were modified.

### 3. Impact Analysis & Test Selection

1. Execute `drupal-static:trace_code_references` to map blast radius across PHP symbols, service IDs, routes, templates, and config keys.
2. Call `drupal-testing:discover_tests` and `drupal-testing:select_tests_for_changeset`.
3. Record selected focused tests, fallback suites, confidence scores, unsupported dynamic references, and affected surfaces lacking test coverage.

### 4. Execute Quality Checks & Regression Tests

1. Call `drupal-testing:run_quality_checks` for read-only analyzers (PHPCS, PHPStan, Twig CS, ESLint, Stylelint).
2. Run selected automated regression scope via `drupal-testing:run_test`. Record execution outcomes and link returned `test_run_id` values.

### 5. Delegate to Specialist Skills (Subagent Isolation)

Route classified changed surfaces to specialized skills in isolated subagent child contexts using payload `{ validation_run_id, requirement_ids, changeset_slice }`:

| Changed Surface | Specialist Skill |
|---|---|
| Active vs sync config, deployment drift | `config-deploy-gate` |
| Update and post-update hooks | `update-hook-safety` |
| Twig, SDC, render paths, theme libraries | `render-path-debugger` |
| Access control decisions and cacheability | `cacheability-access-auditor` |
| EntityQuery field/condition correctness | `entity-query-analyzer` |
| Database query and runtime performance | `query-performance-investigator` |
| Dependency, service, and reference impact | `reference-blast-radius` |

Collect per-specialist response payload `{ specialist_id, verdict, findings, coverage_notes, artifact_path }` and merge into aggregate report.

### 6. Browser & Visual Evidence Verification

1. For HTTP/DOM requirements, verify explicit actor configuration (`anonymous`, `ephemeral_account`, or `preprovisioned_account`).
2. For visual requirements, perform baseline screenshot comparison via `web-observe-capture:compare_screenshot_baseline`.
3. Mark capture-only screenshots without automated diff as requiring human visual review.

### 7. Build Traceability Matrix & Compute Aggregate Verdict

1. Construct Traceability Matrix mapping Requirement ID -> Source -> Actor -> Code Mapping -> Test Level -> Runtime Evidence -> Verdict -> Gaps/Risk.
2. Apply aggregate precedence rule (`FAIL` > `BLOCKED` > `PASS`).
3. Save artifacts under `qa/runs/<validation-run-id>/validation.json` and generate `code-validation-report.md`.

## Report Format

Write `code-validation-report.md` (or Markdown response) containing:

- Executive Summary & Aggregate Verdict (`PASS`, `BLOCKED`, or `FAIL`)
- Preflight & Capability Context (`validation_run_id`, runtime rungs, testing capabilities)
- Changeset Classification & Scope Compliance
- Requirement Traceability Matrix Table
- Specialist Audit Results & Subagent Artifact References
- Quality Check & Regression Test Summary (`test_run_id` references)
- Residual Risks, Coverage Limitations, and Required Human Actions
