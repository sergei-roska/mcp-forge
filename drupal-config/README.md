# Drupal Config Intelligence MCP Server (`drupal-config`)

This is a Model Context Protocol (MCP) server that provides configuration management and intelligence tools for active and staged Drupal configurations. It runs on a live Drupal environment and interacts with active configuration database tables and staging configuration YAML files.

## Features

Exposes the following tools:
1. `inspect_config_object` - Read configuration objects from active storage (database) or sync directory (files) with noise reduction.
2. `diff_active_vs_sync` - Compare active configuration in the database against synchronized files.
3. `trace_config_dependencies` - Determine direct and transitive dependencies of a configuration object.
4. `find_config_owner` - Trace which module, theme, or installation profile provides the default schema for a configuration object.
5. `detect_config_drift` - List all configuration objects where the active configuration differs from the synchronization files.
6. `analyze_config_impact` - Analyze the risks and impacts of deploying changes to a specific configuration object.
7. `inspect_config_split_state` - Query active configuration splits and determine which splits are currently enabled.
8. `inspect_recipe_state` - Summarize applied Drupal Recipes and their configuration states.
9. `summarize_deployment_risk` - Provide a high-level narrative summary of configuration delta risks before deployment.
10. `debug_state_system` - Retrieve allowlisted key-value state values (mirrored from `drupal-db-ops` for availability in config context).

## Installation

You can install this package in two ways:

### Option 1: Global Installation
To use this server globally across multiple projects:
```bash
composer global require drupal-mcp/config
```

### Option 2: Local Installation (Development Dependency)
To install it as a development dependency inside your specific Drupal project:
```bash
composer require --dev drupal-mcp/config
```

## Configuration for MCP Clients

To connect this server to your MCP client (e.g., Claude Desktop, Cursor, Gemini Code Assist), add the corresponding configuration depending on your installation method:

### Option 1: If Installed Globally
If your global composer bin directory is in your `$PATH`, you can use the global executable:
```json
{
  "mcpServers": {
    "drupal-config": {
      "command": "drupal-mcp-config",
      "env": {
        "PROJECT_ROOT": "/path/to/your/drupal/project",
        "DRUSH_OPTIONS_URI": "http://your-site.ddev.site"
      }
    }
  }
}
```
*(If the global bin path is not in your `$PATH`, use `/absolute/path/to/home/.composer/vendor/bin/drupal-mcp-config` as the command).*

### Option 2: If Installed Locally inside a Project
Use the binary located in your project's `vendor/bin` directory. This is the recommended option as the server will automatically detect the `PROJECT_ROOT` based on its location:
```json
{
  "mcpServers": {
    "drupal-config": {
      "command": "/absolute/path/to/your-project/vendor/bin/drupal-mcp-config",
      "env": {
        "DRUSH_OPTIONS_URI": "http://your-site.ddev.site"
      }
    }
  }
}
```

### Environment Variables

| Variable | Required | Description |
|----------|----------|-------------|
| `PROJECT_ROOT` | Optional when installed locally, required when global | Absolute path to the project repository root. |
| `DRUPAL_ROOT` | No | Absolute path to the Drupal web root (where `index.php` and `core/` live). Auto-detected from `web/` or `docroot/` inside `PROJECT_ROOT` if omitted. |
| `DRUSH_OPTIONS_URI` / `DRUSH_URI` | No | Site URI — required for multisite setups or when Drush needs an explicit host to bootstrap. |

## Development and Testing

### Running Smoke Tests
You can verify all tools against a mock Drupal fixture by running:
```bash
php tests/run_smoke_tests.php
```

### Manual Execution / Debugging
You can start the server in stdio transport mode from the command line:
```bash
PROJECT_ROOT=/path/to/your/drupal/project php bin/server.php
```
