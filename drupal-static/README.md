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
If your global composer bin directory is in your `$PATH`, you can use the global executable:
```json
{
  "mcpServers": {
    "drupal-static": {
      "command": "drupal-mcp-static",
      "env": {
        "PROJECT_ROOT": "/path/to/your/drupal/project"
      }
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

### Environment Variables
* `PROJECT_ROOT` (Optional when installed locally, required when global): The absolute path to your project repository.
* `DRUPAL_ROOT` (Optional): The absolute path to the Drupal site root (e.g., where `index.php` and `core/` reside).
  * If omitted, the server will check for `web/core` or `docroot/core` directories inside `PROJECT_ROOT` and use them as the Drupal root. If neither is found, it falls back to using `PROJECT_ROOT`.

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
