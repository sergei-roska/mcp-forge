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

You can install this package in two ways:

### Option 1: Global Installation
To use this server globally across multiple projects:
```bash
composer global require drupal-mcp/db-ops
```

### Option 2: Local Installation (Development Dependency)
To install it as a development dependency inside your specific Drupal project:
```bash
composer require --dev drupal-mcp/db-ops
```

## MCP Client Configuration

To connect this server to your MCP client (e.g., Claude Desktop, Cursor, Gemini Code Assist), add the corresponding configuration depending on your installation method:

### Option 1: If Installed Globally
If your global composer bin directory is in your `$PATH`, you can use the global executable.

Global installations are zero-config if your MCP client executes the server with its working directory set to a folder inside the target Drupal project. Otherwise, you must pass the project root path via the `PROJECT_ROOT` environment variable or `--project-root` CLI argument:

```json
{
  "mcpServers": {
    "drupal-db-ops": {
      "command": "drupal-mcp-db-ops",
      "args": ["--project-root=/path/to/your/drupal/project"]
    }
  }
}
```
*(If the global bin path is not in your `$PATH`, use `/absolute/path/to/home/.composer/vendor/bin/drupal-mcp-db-ops` as the command).*

### Option 2: If Installed Locally inside a Project
Use the binary located in your project's `vendor/bin` directory. This is the recommended option as the server will automatically detect the `PROJECT_ROOT` based on its location:
```json
{
  "mcpServers": {
    "drupal-db-ops": {
      "command": "/absolute/path/to/your-project/vendor/bin/drupal-mcp-db-ops"
    }
  }
}
```

### Configuration Options

| Option / Variable | Required | Description |
|-------------------|----------|-------------|
| `PROJECT_ROOT` / `--project-root` | Optional when installed locally or when executed from the project root; otherwise required | Absolute path to the project repository root. |
| `DRUPAL_ROOT` / `DRUPAL_ROOT` env | No | Absolute path to the Drupal web root. Auto-detected from `web/`, `docroot/`, or project root itself if omitted. |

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

## A guided walkthrough

Imagine an operator who has just connected `drupal-db-ops` to their MCP client, working against a Drupal database with no Drush and no booted kernel in reach — only a direct line to the tables themselves. They want to get a feel for the site's health and configuration purely through what the database can tell them.

They start by getting their bearings on the environment itself:

- **`debug_environment_summary`** reports the Drupal version, maintenance mode, PHP version, and DB driver — the baseline facts before anything else makes sense.
- **`debug_runtime_health`** then runs a composed check across several tables at once, returning an overall `OK` or `WARNING` with whatever alerts it finds — a fast way to know where to look next.

Following that overall read, they walk through each subsystem it touched, one at a time:

- **`debug_watchdog`** queries the log for messages filtered by severity, type, and time range, surfacing anything the site has been complaining about.
- **`debug_queue_state`** inspects queue backlogs — how many items are waiting, how old they are, how many are claimed — revealing whether background processing is keeping up.
- **`debug_cron_state`** reads the last cron run timestamp and lock state, showing whether scheduled tasks are actually firing.
- **`debug_cache_state`** reports on cache bins — how full they are and what fraction of entries look stale.
- **`debug_update_state`** reads installed module schema versions and can scan `.install` files for pending update hooks, flagging schema work that hasn't run yet.
- **`debug_state_system`** looks up allowlisted state keys by name, prefix, or named profile — the canonical way to peek at Drupal's key-value state store directly from SQL.

Wanting one more cross-cutting view before moving on, they pull everything together:

- **`debug_failed_operations`** scans across watchdog, queue, and state in one pass, surfacing errors, stale queues, and cron staleness side by side.

Having built a picture of runtime health, they turn to configuration — the same territory `drupal-config` covers, but reached here through raw SQL instead of a Drush bootstrap:

- **`inspect_config_object`** reads a single configuration object straight from the active DB or the sync files.
- **`diff_active_vs_sync`** compares that same object between the two, showing exactly where they disagree.
- **`detect_config_drift`** widens the lens to every configuration object at once, listing everywhere active and sync have drifted apart.
- **`analyze_config_impact`** takes a drifted object and reasons about the risk and blast radius of deploying a change to it.
- **`summarize_deployment_risk`** closes the loop with a narrative summary, highlighting the highest-risk objects before anything actually ships.

By the end of this walk-through, every tool in the server has played a part — runtime health and configuration state both mapped out from nothing but a direct database connection, no Drush and no Drupal boot required.

## Development

```bash
# Install dependencies
cd drupal-db-ops && composer install

# Run smoke tests (mocked PDO — no live DB required)
php tests/run_smoke_tests.php

# Start server manually for stdio inspection
PROJECT_ROOT=/path/to/drupal php bin/server.php
```
