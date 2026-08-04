---
name: incident-triage
description: Produce a ranked, evidence-backed hypothesis list for a broken, slow, or oddly behaving Drupal site, including when Drupal cannot boot. Use for production or local incident triage, WSOD/bootstrap failures, post-deploy breakage, and read-only diagnosis that must not clear caches or restart services.
---

# Drupal Incident Triage

Given "the site is broken / slow / behaving oddly", produce ranked hypotheses with
evidence. Do not remediate during triage.

Load [`../_shared/mcp-lane-preflight.md`](../_shared/mcp-lane-preflight.md) first. This
skill always runs all three probes. Report the resolved rung, or `unresolved` with failed
probe codes, as the first line of output.

## Guardrails

- Remain report-only. Do not restart services, clear or warm caches, revert config, run
  updates, enable modules, or "fix" the site as part of triage. Clearing caches destroys
  evidence.
- This skill's characteristic failure is a fabricated incident. Apply the shared
  reference's "one signal, one question" mapping strictly: no single failed call becomes a
  hypothesis, and a disagreement between two lanes is only a finding once you have checked
  that both were answering the same question about the same machine.
- Watchdog is "what was happening before the site died", not proof of the fatal that
  killed bootstrap. Bootstrap fatals usually land in the PHP error log, not dblog.
- `debug_watchdog`'s `severity` is exact equality - loop `0`, `1`, `2`, `3` as separate
  calls, never a range operator. Do not generalize that to every tool:
  `debug_failed_operations` takes a real `severity_threshold` range.
- On `WATCHDOG_TABLE_MISSING`, redirect to the configured log channel. Do not report
  "no errors".
- Prefer MCP tools; use Bash only for probe 3, PHP error log reads, and other gaps the
  servers do not cover. Anything that must run *inside* the site goes through `lando` -
  host-side it silently reads the wrong environment. Probe 3 is the deliberate exception:
  its whole purpose is to hit the proxy from outside as a client would, so it stays
  un-prefixed.
- Call `index_status` before local-memory-search. Incomplete embeddings mean keyword-only
  coverage - say so.
- Establish installed Drupal major only as report context. Verify version-sensitive
  remediation ideas against current docs later; this skill does not prescribe fixes.

## Workflow

### 1. Preflight (mandatory)

1. Run probes 1, 2, and 3 from the shared reference.
2. Emit first report line: `Lane: rung N (execution=...)`, or `Lane: unresolved` with
   failed probe codes when the observations do not establish a rung.
3. If probe 1 fails, record the exact error code but still finish probes 2 and 3. Mark
   the DB lane unavailable; do not call the environment down unless independent bootstrap
   or HTTP evidence supports that conclusion.
4. If probe 3 shows 502/503/timeout while probe 2 succeeded: lead with appserver/proxy
   down. Drush success does not refute that.
5. If probe 3 shows 500: stack serves; application error path is in play.
6. At rung 2, state blind spots: no route/service/plugin registry.

### 2. Signals

Prefer `drupal-ops` at rung 3; use `drupal-db-ops` at rung 2 for the same debug_* tools.

1. `debug_runtime_health` first - it is the aggregate cron/updates/maintenance check built
   for an unknown site state, and one call tells you which of the steps below is worth
   drilling into. Its OK/WARNING verdict is orientation, not a root cause.
2. `debug_failed_operations` for the cross-domain failure scan. Its `severity_threshold`
   *is* a range ("at or below"), so a single call covers Emergency through Error - unlike
   `debug_watchdog` below.
3. `debug_watchdog` for the incident time window. Here severity is exact equality, so loop
   `0`, `1`, `2`, `3` as separate calls. The tool has no pagination cursor: when a result
   reaches its limit, split the time window or narrow type/query filters and report any
   remaining bounded coverage.
4. Remember watchdog text search matches the message template and serialized `variables`,
   not necessarily the fully rendered message. Say so when reporting "no matches".
5. Before concluding from watchdog alone, read the PHP error log. Check `.lando/php.ini`
   for an `error_log` directive first: absent one, PHP fatals go to the appserver
   container's log rather than any host path, so read them with `lando logs -s appserver`
   (add `--follow` only for a live reproduction). If a path is configured, it is a path
   *inside* the container - reach it through `lando`, never by reading the host filesystem.
   Treat missing log access as a coverage gap, not as "no fatal".

### 3. Subsystems

Still read-only. Distinguish stuck infrastructure from application bugs:

1. `debug_queue_state`
2. `debug_cron_state`
3. `debug_cache_state` (bin health only - not proof of a root cause by itself)
4. `debug_update_state`
5. `debug_state_system`

Record anomalies as hypotheses with evidence, not as automatic root causes.

### 4. Config angle

If the complaint is post-deploy, or drift is plausible:

1. `detect_config_drift` / `summarize_deployment_risk` on the available lane.
2. Honor `meta.degraded` and truncation rules from the shared preflight.
3. Hand detailed gate work to `config-deploy-gate`. Do not import config here.

### 5. Code angle (available at rung 1+)

1. Take the strongest error string / class / file from logs.
2. `local-memory-search`: `search_hybrid` or keyword search on that string after
   `index_status`.
3. Use `trace_path` / `find_callers` only for real PHP symbols when walking from a fatal
   toward an entry point.
4. `drupal-static` `trace_runtime_to_code` to map a runtime symbol from a stack trace to
   a file. Filter finder noise yourself; do not trust the derived `module` field.
5. Search prior art in the repo (and project memory if available) for the same failure.

### 6. Rank hypotheses

Order by evidence strength:

- **Strong**: multi-probe agreement (e.g. curl 502 + appserver symptoms) or a stack trace
  mapped to a concrete file
- **Moderate**: watchdog/ops anomaly aligned with the time window, or degraded config risk
- **Weak**: single-tool anomaly, truncated search, or prior-art similarity only
- **Ruled out**: contradicted by a dedicated probe (name the probe)

Every hypothesis must state which rung produced its evidence and which blind spots remain.

## Report

Return Markdown in the response unless the user names a file path. Do not modify the site.

Include:

1. Lane / rung (first line)
2. Probe results (DB, bootstrap, HTTP status class)
3. Ranked hypotheses with evidence and strength
4. Watchdog / PHP-log coverage notes (`WATCHDOG_TABLE_MISSING`, log unread, etc.)
5. Subsystem anomalies worth a human look
6. Config handoff status (none / suspected / handed to config-deploy-gate)
7. Code pointers (file paths) when mapped
8. Explicit list of actions NOT taken (no cache clear, no restart, no config revert)
9. Suggested next diagnostic step only - not a remediation script

Never claim the fatal is identified solely because watchdog was empty.
