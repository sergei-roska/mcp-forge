# Drupal Content Model MCP Server (`drupal-content`)

This is a Model Context Protocol (MCP) server that provides tools for introspecting content models, fields, vocabularies, and user permissions from a live bootstrapped Drupal runtime via Drush.

It uses a Drush adapter to execute read-only PHP code on your local environment (supporting Lando, DDEV, vendor-based Drush, and global Drush configurations).

## Features

Exposes the following tools:
1. `inspect_content_types` - Summarizes node bundles and editorial settings.
2. `inspect_media_types` - Summarizes media bundles and source plugins.
3. `inspect_taxonomy_models` - Summarizes vocabularies and term architecture.
4. `inspect_field_usage` - Queries field usage across bundles with pagination.
5. `inspect_reference_graph` - Shows entity reference edges between bundles.
6. `summarize_editorial_model` - Produces a narrative summary of the content model.
7. `inspect_display_modes` - Summarizes view mode and form mode usage.
8. `inspect_revisioning` - Explains revisioning defaults and UI implications.
9. `inspect_translation` - Summarizes translatability at entity and bundle levels.
10. `inspect_moderation` - Maps bundles to content moderation workflows.
11. `inspect_entity_types` - Lists entity type IDs, labels, providers, and capabilities.
12. `inspect_bundles` - Lists bundles for a given entity type.
13. `inspect_fields` - Lists fields registered on an entity.
14. `inspect_menus` - Retrieves the list of all system and custom menus.
15. `inspect_vocabularies` - Retrieves the list of active taxonomy vocabularies.
16. `inspect_permissions` - Gets defined user permissions and their provider modules.

## Installation

You can install this package in two ways:

### Option 1: Global Installation
To use this server globally across multiple projects:
```bash
composer global require drupal-mcp/content
```

### Option 2: Local Installation (Development Dependency)
To install it as a development dependency inside your specific Drupal project:
```bash
composer require --dev drupal-mcp/content
```

## Configuration for MCP Clients

To connect this server to your MCP client (e.g., Claude Desktop, Cursor, Gemini Code Assist), add the corresponding configuration depending on your installation method:

### Option 1: If Installed Globally
If your global composer bin directory is in your `$PATH`, you can use the global executable:
```json
{
  "mcpServers": {
    "drupal-content": {
      "command": "drupal-mcp-content",
      "env": {
        "PROJECT_ROOT": "/path/to/your/drupal/project",
        "DRUSH_OPTIONS_URI": "http://your-drupal-site.ddev.site"
      }
    }
  }
}
```
*(If the global bin path is not in your `$PATH`, use `/absolute/path/to/home/.composer/vendor/bin/drupal-mcp-content` as the command).*

### Option 2: If Installed Locally inside a Project
Use the binary located in your project's `vendor/bin` directory. This is the recommended option as the server will automatically detect the `PROJECT_ROOT` based on its location:
```json
{
  "mcpServers": {
    "drupal-content": {
      "command": "/absolute/path/to/your-project/vendor/bin/drupal-mcp-content",
      "env": {
        "DRUSH_OPTIONS_URI": "http://your-drupal-site.ddev.site"
      }
    }
  }
}
```

### Environment Variables
* `PROJECT_ROOT` (Optional when installed locally, required when global): The absolute path to your project repository.
* `DRUPAL_ROOT` (Optional): The absolute path to the Drupal site root (e.g., where `index.php` and `core/` reside).
* `DRUSH_OPTIONS_URI` or `DRUSH_URI` (Optional): Mapped URI of the site if you run a multisite setup or need to route Drush correctly.

## Development and Testing

### Running Smoke Tests
You can verify all tools against a mock Drupal test runner:
```bash
php tests/run_smoke_tests.php
```
