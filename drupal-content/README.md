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
If your global composer bin directory is in your `$PATH`, you can use the global executable.

Global installations are zero-config if your MCP client executes the server with its working directory set to a folder inside the target Drupal project. Otherwise, you must pass the project root path via the `PROJECT_ROOT` environment variable or `--project-root` CLI argument:

```json
{
  "mcpServers": {
    "drupal-content": {
      "command": "drupal-mcp-content",
      "args": ["--project-root=/path/to/your/drupal/project"],
      "env": {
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

### Configuration Options
* **`PROJECT_ROOT` / `--project-root`** (Optional when installed locally or when executed from the project root; otherwise required): The absolute path to your project repository.
* **`DRUPAL_ROOT` / `DRUPAL_ROOT` env** (Optional): The absolute path to the Drupal site root (e.g., where `index.php` and `core/` reside).
* **`DRUSH_OPTIONS_URI` / `DRUSH_URI`** (Optional): Mapped URI of the site if you run a multisite setup or need to route Drush correctly.

## A guided walkthrough

Imagine an editor freshly onboarded to a Drupal site who has connected `drupal-content` to their MCP client and wants to build a mental map of the content model before writing a single word.

They start at the widest angle, asking what kinds of things this site even knows how to store:

- **`inspect_entity_types`** lists every entity type on the site — its ID, label, provider module, and capabilities — the very first orientation point.
- **`inspect_bundles`** then narrows in on one entity type at a time, listing the specific bundles that live under it.

Nodes are the most familiar territory, so they look there first, then branch out to the other content-bearing entities:

- **`inspect_content_types`** summarizes each node bundle and its editorial settings.
- **`inspect_media_types`** does the same for media bundles, surfacing which source plugins back each one.
- **`inspect_taxonomy_models`** and **`inspect_vocabularies`** together reveal how terms are organized — the former summarizing vocabulary and term architecture, the latter listing the active vocabularies themselves.

Having named the bundles, they want to know what's actually inside them:

- **`inspect_fields`** lists the fields registered on a given entity.
- **`inspect_field_usage`** goes further, paginating through field usage across every bundle to see where a given field reappears.
- **`inspect_reference_graph`** then draws the connections between bundles, showing how entities reference one another.

Curious about how content is presented and evolves once it exists, they explore the editorial machinery around it:

- **`inspect_display_modes`** summarizes which view modes and form modes are in use.
- **`inspect_revisioning`** explains the revisioning defaults and what they mean for the editing UI.
- **`inspect_translation`** shows how translatable each entity and bundle is.
- **`inspect_moderation`** maps bundles to their content moderation workflows, revealing which content needs approval before it goes live.

Rounding out the picture with the site's navigation and access model:

- **`inspect_menus`** retrieves every system and custom menu.
- **`inspect_permissions`** lists the permissions defined across the site and the modules that provide them.

Finally, with every angle explored, they ask for it all to be tied together:

- **`summarize_editorial_model`** produces a narrative summary of the entire content model, weaving entity types, bundles, fields, and workflows into one coherent story.

By the end of this walk-through, every tool in the server has contributed a piece — not to catch anything broken, but to turn an unfamiliar Drupal site into a place the editor now understands from the ground up.

## Development and Testing

### Running Smoke Tests
You can verify all tools against a mock Drupal test runner:
```bash
php tests/run_smoke_tests.php
```
