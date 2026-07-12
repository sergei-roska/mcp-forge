# Drupal Static Analyzer MCP Server (`drupal-static`)

This is a Model Context Protocol (MCP) server that provides static code analysis tools for Drupal codebases. It executes statically over files on disk and does not require a database connection, bootstrapped Drupal kernel, web server, or Drush.

It uses `nikic/php-parser` for PHP AST analysis and `symfony/yaml` for routing/services configuration parsing.

## Features

Statically analyzes and exposes the following tools:
1. `list_custom_modules` - Scans the directory tree to list installed custom modules and their paths.
2. `find_hook_implementations` - Locates where specific Drupal hooks (e.g., `hook_node_insert`) are implemented.
3. `find_service_definitions` - Maps service IDs and PHP classes defined in `*.services.yml` files.
4. `find_event_subscribers` - Identifies Symfony event subscribers configured in service files or classes.
5. `find_plugin_classes` - Searches for classes annotated or registered as plugins (e.g. Blocks).
6. `find_form_classes` - Maps form class names to their PHP file paths.
7. `find_controller_handlers` - Maps route definitions inside `*.routing.yml` files to controller classes/methods.
8. `find_preprocess_functions` - Identifies theme preprocess functions (e.g., `template_preprocess_node`).
9. `find_drush_commands` - Scans for classes defining custom Drush commands.
10. `trace_runtime_to_code` - Unified entry point to resolve a runtime symbol (hook, route, service, etc.) back to its static file location.
11. `summarize_code_inventory` - Generates a narrative overview summarizing custom modules, total routes, and services discovered.
12. `read_sync_config` - Reads active synchronization configurations (`config/sync/*.yml`) from disk.

## Installation

You can install this package in two ways:

### Option 1: Global Installation
To use this server globally across multiple projects:
```bash
composer global require drupal-mcp/static
```

### Option 2: Local Installation (Development Dependency)
To install it as a development dependency inside your specific Drupal project:
```bash
composer require --dev drupal-mcp/static
```

## Configuration for MCP Clients

To connect this server to your MCP client (e.g., Claude Desktop, Cursor, Gemini Code Assist), add the corresponding configuration depending on your installation method:

### Option 1: If Installed Globally
If your global composer bin directory is in your `$PATH`, you can use the global executable.

Global installations are zero-config if your MCP client executes the server with its working directory set to a folder inside the target Drupal project. Otherwise, you must pass the project root path via the `PROJECT_ROOT` environment variable or `--project-root` CLI argument:

```json
{
  "mcpServers": {
    "drupal-static": {
      "command": "drupal-mcp-static",
      "args": ["--project-root=/path/to/your/drupal/project"]
    }
  }
}
```
*(If the global bin path is not in your `$PATH`, use `/absolute/path/to/home/.composer/vendor/bin/drupal-mcp-static` as the command).*

### Option 2: If Installed Locally inside a Project
Use the binary located in your project's `vendor/bin` directory. This is the recommended option as the server will automatically detect the `PROJECT_ROOT` based on its location:
```json
{
  "mcpServers": {
    "drupal-static": {
      "command": "/absolute/path/to/your-project/vendor/bin/drupal-mcp-static"
    }
  }
}
```

### Configuration Options
* **`PROJECT_ROOT` / `--project-root`** (Optional when installed locally or when executed from the project root; otherwise required): The absolute path to your project repository.
* **`DRUPAL_ROOT` / `getenv('DRUPAL_ROOT')`** (Optional): The absolute path to the Drupal site root (e.g., where `index.php` and `core/` reside).
  * If omitted, the server will check for `web/core` or `docroot/core` directories inside `PROJECT_ROOT` and use them as the Drupal root. If neither is found, it falls back to using `PROJECT_ROOT`.

## A guided walkthrough

Imagine a developer who has just cloned a Drupal codebase — no database, no bootstrapped kernel, no Drush available yet — and has connected `drupal-static` to their MCP client to make sense of it purely by reading the files on disk.

They start by finding out what custom code even exists:

- **`list_custom_modules`** scans the directory tree and lists every custom module along with its path — the map before the territory.

Picking one module, they start asking how it plugs into Drupal's various extension points:

- **`find_hook_implementations`** locates where specific hooks, like `hook_node_insert`, are implemented across the codebase.
- **`find_service_definitions`** maps the service IDs and PHP classes declared in `*.services.yml` files.
- **`find_event_subscribers`** identifies Symfony event subscribers configured either in those service files or directly in classes.
- **`find_plugin_classes`** searches for classes registered or annotated as plugins, such as blocks.
- **`find_form_classes`** maps form class names to the PHP files that define them.
- **`find_controller_handlers`** connects route definitions in `*.routing.yml` files to the controller classes and methods that actually handle them.
- **`find_preprocess_functions`** locates theme preprocess functions like `template_preprocess_node`.
- **`find_drush_commands`** scans for classes defining custom Drush commands, rounding out the picture of how this module can be operated.

Now holding a scattered set of facts about hooks, services, routes, and forms, they want a single way to jump from a runtime concept straight to its source:

- **`trace_runtime_to_code`** takes a runtime symbol — a hook name, a route, a service ID — and resolves it back to the exact file it lives in, unifying everything the earlier tools surfaced individually.

Curious about configuration as well as code, they check what's checked into the sync directory:

- **`read_sync_config`** reads the active synchronization configuration files straight from disk, no database required.

Finally, with the module explored piece by piece, they ask for the overview they could have started with — but now fully understand:

- **`summarize_code_inventory`** produces a narrative overview of custom modules, total routes, and services discovered across the codebase.

By the end of this walk-through, every tool in the server has contributed to turning an unfamiliar codebase into a well-mapped one — entirely from static analysis, with nothing running.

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
