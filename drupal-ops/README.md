# Drupal Ops MCP Server (`drupal-ops`)

MCP server for Drupal site operations and runtime debugging. Exposes 14 read-only tools that run via Drush against a live bootstrapped Drupal runtime — covering logs, queues, cache bins, cron, pending updates, health checks, and DI container introspection.

Supports Lando, DDEV, vendor-based Drush, and global Drush.

## Tools

### Debug / operations (9 tools)

| Tool | Description |
|------|-------------|
| `debug_watchdog` | Query the watchdog log with filters for severity, type, message text, time range, UID. |
| `debug_queue_state` | Inspect queue backlogs — item counts, ages, claimed item counts. |
| `debug_cron_state` | Read cron last-run timestamp, status (`OK` / `STALE_OVER_24H` / `NEVER_RUN`), and lock state. |
| `debug_cache_state` | Report cache bin existence, entry counts, and stale entry ratios. |
| `debug_update_state` | Detect pending schema updates (`update.update_hook_registry`) and entity definition changes. |
| `debug_environment_summary` | Summarize Drupal version, maintenance mode, PHP version, and DB driver. |
| `debug_state_system` | Retrieve allowlisted Drupal state keys by name, prefix, or named profile (`cron`, `maintenance`, `update`). Mirrored for availability in ops context; canonical SQL impl lives in `drupal-db-ops`. |
| `debug_runtime_health` | Aggregate health check across cron, updates, and maintenance mode — returns `OK` or `WARNING` with alerts and optional recommendations. |
| `debug_failed_operations` | Cross-domain scan for failures: watchdog errors, stale queues, pending updates, and cron staleness. |

### Runtime introspection (5 tools)

| Tool | Description |
|------|-------------|
| `inspect_modules` | List enabled modules with machine name, human name, and version. Supports SharedArgs pagination and query. |
| `inspect_services` | List registered DI container services with their IDs and class names. Paginated. |
| `inspect_plugins` | List registered plugins across block, filter, condition, and queue-worker types. Supports SharedArgs. |
| `inspect_routes` | List or look up routes by name substring, path substring, or exact path match. Paginated. |
| `search_runtime_objects` | Cross-search entity types, modules, and routes by a single query string. |

## Installation

You can install this package in two ways:

### Option 1: Global Installation
To use this server globally across multiple projects:
```bash
composer global require drupal-mcp/ops
```

### Option 2: Local Installation (Development Dependency)
To install it as a development dependency inside your specific Drupal project:
```bash
composer require --dev drupal-mcp/ops
```

## MCP Client Configuration

To connect this server to your MCP client (e.g., Claude Desktop, Cursor, Gemini Code Assist), add the corresponding configuration depending on your installation method:

### Option 1: If Installed Globally
If your global composer bin directory is in your `$PATH`, you can use the global executable:
```json
{
  "mcpServers": {
    "drupal-ops": {
      "command": "drupal-mcp-ops",
      "env": {
        "PROJECT_ROOT": "/path/to/your/drupal/project",
        "DRUSH_OPTIONS_URI": "http://your-site.ddev.site"
      }
    }
  }
}
```
*(If the global bin path is not in your `$PATH`, use `/absolute/path/to/home/.composer/vendor/bin/drupal-mcp-ops` as the command).*

### Option 2: If Installed Locally inside a Project
Use the binary located in your project's `vendor/bin` directory. This is the recommended option as the server will automatically detect the `PROJECT_ROOT` based on its location:
```json
{
  "mcpServers": {
    "drupal-ops": {
      "command": "/absolute/path/to/your-project/vendor/bin/drupal-mcp-ops",
      "env": {
        "DRUSH_OPTIONS_URI": "http://your-site.ddev.site"
      }
    }
  }
}
```

### Environment variables

| Variable | Required | Description |
|----------|----------|-------------|
| `PROJECT_ROOT` | Optional when installed locally, required when global | Absolute path to the project repository root. |
| `DRUPAL_ROOT` | No | Absolute path to the Drupal web root (where `index.php` and `core/` live). Auto-detected from `web/` or `docroot/` inside `PROJECT_ROOT` if omitted. |
| `DRUSH_OPTIONS_URI` / `DRUSH_URI` | No | Site URI — required for multisite setups or when Drush needs an explicit host to bootstrap. |

## Activation model

`drupal-ops` is a runtime server (MCP #4). Enable it alongside `drupal-static` (MCP #1) for typical operations/debugging work. Do not enable it together with `drupal-db-ops` (MCP #6) — those two servers are mutually exclusive alternatives (same data, different execution paths).

## Development

```bash
# Run smoke tests (no live site required — uses mock adapter)
php tests/run_smoke_tests.php

# Start server manually for stdio inspection
PROJECT_ROOT=/path/to/drupal php bin/server.php
```
