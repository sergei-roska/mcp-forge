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
If your global composer bin directory is in your `$PATH`, you can use the global executable.

Global installations are zero-config if your MCP client executes the server with its working directory set to a folder inside the target Drupal project. Otherwise, you must pass the project root path via the `PROJECT_ROOT` environment variable or `--project-root` CLI argument:

```json
{
  "mcpServers": {
    "drupal-config": {
      "command": "drupal-mcp-config",
      "args": ["--project-root=/path/to/your/drupal/project"],
      "env": {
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

### Configuration Options

| Option / Variable | Required | Description |
|-------------------|----------|-------------|
| `PROJECT_ROOT` / `--project-root` | Optional when installed locally or when executed from the project root; otherwise required | Absolute path to the project repository root. |
| `DRUPAL_ROOT` / `DRUPAL_ROOT` env | No | Absolute path to the Drupal web root (where `index.php` and `core/` live). Auto-detected from `web/` or `docroot/` inside `PROJECT_ROOT` if omitted. |
| `DRUSH_OPTIONS_URI` / `DRUSH_URI` | No | Site URI — required for multisite setups or when Drush needs an explicit host to bootstrap. |

## A guided walkthrough

Imagine a site builder who has just wired `drupal-config` into their MCP client and wants to understand, top to bottom, what's really going on inside their Drupal site's configuration before they touch anything.

They start close to the ground, looking at one object at a time:

- **`inspect_config_object`** reads a single configuration object — say, a content type's field settings — straight from active storage or the sync directory, with the noise stripped away so only what matters is visible.

Curious whether what's live on the site still matches what's checked into the sync files, they zoom out:

- **`diff_active_vs_sync`** lays the active database configuration side by side with the sync YAML, showing exactly where the two have drifted apart.

That single object doesn't exist in isolation, so they trace its connections:

- **`trace_config_dependencies`** walks the direct and transitive dependencies of that object, revealing everything that would need to come along if it were exported or imported.
- **`find_config_owner`** answers a different question about the same object — which module, theme, or installation profile actually ships its default schema, tracing it back to its origin.

Wanting the bigger picture across the whole site rather than one object at a time, they broaden their view:

- **`detect_config_drift`** surveys every configuration object at once, surfacing the full list where active and synchronized versions disagree.
- **`analyze_config_impact`** takes one of those drifted objects and reasons about what deploying a change to it would actually touch — the blast radius, not just the diff.

Before going further, they check two features of the site's configuration architecture that shape how everything else behaves:

- **`inspect_config_split_state`** reports which configuration splits are currently active, clarifying which environment-specific overrides are in play.
- **`inspect_recipe_state`** summarizes which Drupal Recipes have been applied and what configuration state each left behind.

With all of that context gathered, they ask for the story to be told back to them in plain language:

- **`summarize_deployment_risk`** weaves the drift, dependencies, impact, splits, and recipes into a single narrative summary of what a deployment right now would mean.

Finally, chasing one detail that configuration alone doesn't explain, they reach one step further into runtime state:

- **`debug_state_system`** looks up allowlisted key-value state entries, filling in the one piece of the picture that lives outside configuration proper.

By the end of this walk-through, every tool in the server has played a part — not in hunting for what's broken, but in building, piece by piece, a complete and confident picture of a Drupal site's configuration landscape.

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
