---
name: incident-triage
description: Produce a ranked, evidence-backed hypothesis list for a broken, slow, or oddly behaving Drupal site or failing test run, correlating watchdog, non-bootstrap runtime logs, test artifacts, and code reference edges. Use when triaging site incidents, debugging WSOD or bootstrap failures, isolating test run failures, or investigating post-deploy breakage.
---


# Drupal Incident Triage (incident-triage)

Isolate runtime errors, site failures, and test breakdowns by correlating watchdog evidence, non-bootstrap runtime logs, test artifacts, and static reference edges.

Load [`../_shared/mcp-lane-preflight.md`](../_shared/mcp-lane-preflight.md) first. This skill always runs preflight probes. Report resolved lane or unresolved error codes.

## Guardrails

- Remain report-only. Do not restart services, clear/warm caches, revert config, run database updates, or alter code during triage.
- Never present likelihood alone as root-cause proof. Every hypothesis must list confirming evidence and falsifying/contradicting evidence.
- Watchdog records events before site failure; it does not capture fatal errors that prevent Drupal bootstrap. Check non-bootstrap runtime logs for bootstrap fatals.
- If `WATCHDOG_TABLE_MISSING` occurs or watchdog is empty, inspect runtime logs via `drupal-ops:inspect_runtime_logs` (CLI PHP, PHP-FPM, webserver, container logs). Missing log access is an explicit coverage gap, not proof of clean logs.
- Correlate test execution failures using `drupal-testing:collect_test_artifacts` for a given `test_run_id`.
- Call `index_status` before `local-memory-search`. Note any embedding gaps explicitly.

## Workflow

### 1. Preflight & Runtime Capability Resolution

1. Run preflight probes 1, 2, and 3 from shared reference `mcp-lane-preflight.md`.
2. Output resolved lane (Rung 1, 2, 3, or 4) or unresolved probe failure codes.
3. Note operational blind spots associated with current runtime rung.

### 2. Log & Evidence Correlation

1. Execute `debug_runtime_health` and `debug_failed_operations` for general health and failure overview.
2. Query watchdog entries via `debug_watchdog` for the relevant time window across severity levels 0 to 3.
3. Call `drupal-ops:inspect_runtime_logs` to examine non-bootstrap system logs (PHP-FPM, webserver, CLI, container stderr/stdout) for errors missed by watchdog.
4. If triaging a test failure, fetch artifacts via `drupal-testing:collect_test_artifacts` using `test_run_id` (PHPUnit XML, stack traces, watchdog snapshot, browser traces, SQL logs).

### 3. Subsystem & Configuration Checks

1. Inspect queue, cron, cache, and update states via `debug_queue_state`, `debug_cron_state`, `debug_cache_state`, `debug_update_state`.
2. If post-deploy breakage is suspected, run `detect_config_drift` and `summarize_deployment_risk`. Hand detailed config diffs to `config-deploy-gate`.

### 4. Code & Reference Tracing

1. Extract core exception messages, class names, or fatal stack traces from logs or test artifacts.
2. Search codebase with `local-memory-search` or `grep_search`.
3. Use `drupal-static:trace_code_references` to trace affected PHP symbols, service IDs, routes, and config keys to identify blast radius and entry points.

### 5. Formulate & Rank Evidence-Backed Hypotheses

Structure every hypothesis with:
- Hypothesis Statement
- Rank Strength (Strong, Moderate, Weak, Ruled Out)
- Confirming Evidence (specific log lines, stack traces, status codes, test outputs)
- Falsifying / Contradicting Evidence (counter-probes, passed assertions, clean log segments)
- Runtime Rung & Coverage Blind Spots

## Report Format

Return Markdown report containing:

- Incident Context & Resolved Runtime Lane (First line)
- Probe Results & Environment Capabilities
- Ranked Hypotheses Table (Rank, Hypothesis, Confirming Evidence, Falsifying Evidence, Confidence)
- Log & Test Artifact Coverage Summary (`test_run_id`, watchdog status, runtime log availability)
- Subsystem & Config Anomaly Summary
- Code Pointers & Blast Radius References
- Actions Explicitly NOT Taken (No cache clear, no service restart, no code edits)
- Recommended Next Diagnostic Step
