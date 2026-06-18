# Drupal DB-Ops MCP Server (`drupal-db-ops`)

MCP server for Drupal database operations via **direct PDO** — no Drupal container, no Drush, no web server required. Reads `settings.php` to obtain credentials and connects directly to the database.

This server is the lightweight alternative to `drupal-ops` and `drupal-config`. Enable it when only DB facts are needed and no Drupal kernel boot is available or desired.

> **Mutual exclusivity**: Never enable `drupal-db-ops` together with `drupal-ops` or `drupal-config` — they cover the same data via different execution paths. Use one at a time.

## Tools

### Debug / operations — SQL-only (9 tools)

| Tool | SQL target | Description |
|------|-----------|-------------|
| `debug_watchdog` | `watchdog` | Query the watchdog log with filters for severity, type, message text, and time range. |
| `debug_queue_state` | `queue` | Inspect queue backlogs — item counts, ages, claimed item counts. |
| `debug_cron_state` | `key_value` + `semaphore` | Read cron last-run timestamp and lock state from DB state. |
| `debug_cache_state` | `cache_*` | Report cache bin existence, entry counts, and stale entry ratios. |
| `debug_update_state` | `key_value` (system.schema) | Read installed module schema versions; optionally scan .install files for pending hooks. |
| `debug_environment_summary` | `key_value` + `Drupal.php` | Summarize Drupal version, maintenance mode, PHP version, and DB driver. |
| `debug_state_system` | `key_value` (state) | **Canonical SQL implementation.** Retrieve allowlisted Drupal state keys by name, prefix, or named profile. |
| `debug_runtime_health` | composed SQL reads | Aggregate health check — returns `OK` or `WARNING` with alerts. |
| `debug_failed_operations` | `watchdog` + `queue` + `key_value` | Cross-domain scan for failures: errors, stale queues, and cron staleness. |

### Config — SQL-only (5 tools)

| Tool | SQL target | Description |
|------|-----------|-------------|
| `inspect_config_object` | `config` table | Read a config object from active DB or config/sync files. |
| `diff_active_vs_sync` | `config` table + files | Diff one config object between active DB and sync file. |
| `detect_config_drift` | `config` table + files | Scan all config for drift between active DB and config/sync directory. |
| `analyze_config_impact` | derived from diff | Analyze deployment impact of a config object — risk level, touched domains, follow-ups. |
| `summarize_deployment_risk` | derived from drift | Narrative deployment risk summary with highest-risk objects highlighted. |

## Installation

```bash
cd drupal-db-ops
composer install
```

## MCP client configuration

```json
{
  "mcpServers": {
    "drupal-db-ops": {
      "command": "php",
      "args": ["/path/to/mcp-forge/drupal-db-ops/bin/server.php"],
      "env": {
        "PROJECT_ROOT": "/path/to/your/drupal/project",
        "DRUPAL_ROOT": "/path/to/your/drupal/project/web"
      }
    }
  }
}
```

### Environment variables

| Variable | Required | Description |
|----------|----------|-------------|
| `PROJECT_ROOT` | Yes | Absolute path to the project repository root. |
| `DRUPAL_ROOT` | No | Absolute path to the Drupal web root. Auto-detected from `web/`, `docroot/`, or project root itself if omitted. |

> `DRUSH_OPTIONS_URI` is **not used** — this server does not call Drush.

## How credentials are resolved

1. The adapter includes `{DRUPAL_ROOT}/sites/default/settings.php` in an isolated scope.
2. The `$databases` variable is captured.
3. A PDO connection is created from `$databases['default']['default']`.
4. The connection is cached for the lifetime of the request.

Supported drivers: **MySQL / MariaDB** (`mysql`) and **PostgreSQL** (`pgsql`).

## Drupal root auto-detection

If `DRUPAL_ROOT` is not set, the adapter checks in order:

1. `{PROJECT_ROOT}/web/core` → uses `web/`
2. `{PROJECT_ROOT}/docroot/core` → uses `docroot/`
3. Falls back to `{PROJECT_ROOT}` itself

## Activation model

`drupal-db-ops` is MCP #6. Enable it alongside `drupal-static` (MCP #1) when you need DB inspection without a running site or Drush. **Do not enable together with** `drupal-ops` (#4) or `drupal-config` (#2) — use those when Drush is available.

## Development

```bash
# Install dependencies
cd drupal-db-ops && composer install

# Run smoke tests (mocked PDO — no live DB required)
php tests/run_smoke_tests.php

# Start server manually for stdio inspection
PROJECT_ROOT=/path/to/drupal php bin/server.php
```
