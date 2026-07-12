# Drupal Render MCP Server (`drupal-render`)

MCP server for Drupal render pipeline and theming inspection. Exposes 10 read-only tools that run via Drush against a live bootstrapped Drupal runtime — covering active theme state, template suggestion resolution, preprocess chains, render arrays, library attachments, block placement, Single Directory Components (SDC), and installed theme listing.

Supports Lando, DDEV, vendor-based Drush, and global Drush.

## Tools

### Render / theming (9 tools)

| Tool | Description |
|------|-------------|
| `inspect_theme_state` | Report active front-end theme, admin theme, base theme chain, regions, and theme path. |
| `inspect_template_suggestions` | List all template suggestions for a theme hook, ordered by priority. |
| `trace_template_resolution` | Trace how Drupal resolves a theme hook to a template file — template name, path, type, and preprocess functions. |
| `find_preprocess_chain` | List all preprocess functions registered for a theme hook in order of execution. |
| `inspect_render_array` | Build and preview the render array for a node or block entity, stripped of cache and attached metadata. |
| `inspect_library_attachments` | List CSS/JS libraries and drupalSettings keys attached to a node or block render array. |
| `inspect_blocks_and_regions` | List all blocks placed in the default theme, optionally filtered by region. |
| `inspect_sdc_components` | List Single Directory Components (SDC) registered in the site, or inspect a specific component by ID. |
| `summarize_render_path` | One-shot summary of the full render path for a node or block: theme hook, template, preprocess count, and attached libraries. |

### Theme management (1 tool)

| Tool | Description |
|------|-------------|
| `inspect_themes` | List installed Drupal themes with machine name, human name, default/admin status, and enabled state. Supports SharedArgs pagination and query. |

## Installation

You can install this package in two ways:

### Option 1: Global Installation
To use this server globally across multiple projects:
```bash
composer global require drupal-mcp/render
```

### Option 2: Local Installation (Development Dependency)
To install it as a development dependency inside your specific Drupal project:
```bash
composer require --dev drupal-mcp/render
```

## MCP Client Configuration

To connect this server to your MCP client (e.g., Claude Desktop, Cursor, Gemini Code Assist), add the corresponding configuration depending on your installation method:

### Option 1: If Installed Globally
If your global composer bin directory is in your `$PATH`, you can use the global executable.

Global installations are zero-config if your MCP client executes the server with its working directory set to a folder inside the target Drupal project. Otherwise, you must pass the project root path via the `PROJECT_ROOT` environment variable or `--project-root` CLI argument:

```json
{
  "mcpServers": {
    "drupal-render": {
      "command": "drupal-mcp-render",
      "args": ["--project-root=/path/to/your/drupal/project"],
      "env": {
        "DRUSH_OPTIONS_URI": "http://your-site.ddev.site"
      }
    }
  }
}
```
*(If the global bin path is not in your `$PATH`, use `/absolute/path/to/home/.composer/vendor/bin/drupal-mcp-render` as the command).*

### Option 2: If Installed Locally inside a Project
Use the binary located in your project's `vendor/bin` directory. This is the recommended option as the server will automatically detect the `PROJECT_ROOT` based on its location:
```json
{
  "mcpServers": {
    "drupal-render": {
      "command": "/absolute/path/to/your-project/vendor/bin/drupal-mcp-render",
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

## Activation model

`drupal-render` is a runtime server (MCP #5). Enable it alongside `drupal-static` (MCP #1) for theme/render debugging. `inspect_themes` is relocated from `drupal-runtime-inspect` and complements `inspect_theme_state`.

## A guided walkthrough

Imagine a theme developer who has just connected `drupal-render` to their MCP client and wants to understand, from the outside in, how a page on this site actually gets to the screen.

They start with the theme layer itself, before touching any single page:

- **`inspect_themes`** lists every installed theme, with machine name, human name, default/admin status, and whether it's enabled — the roster of what's available.
- **`inspect_theme_state`** then zooms in on what's actually active: the front-end theme, admin theme, base theme chain, defined regions, and theme path.
- **`inspect_blocks_and_regions`** shows what's actually placed into those regions, optionally filtered down to just one.
- **`inspect_sdc_components`** rounds out the theme-level view by listing registered Single Directory Components, or inspecting one specific component by ID.

With the theme's shape established, they pick a concrete node and follow it all the way through the render pipeline:

- **`inspect_render_array`** builds and previews the render array for that node or block, stripped of cache and attached metadata so only the structure remains.
- **`inspect_template_suggestions`** lists every template suggestion available for its theme hook, in priority order.
- **`trace_template_resolution`** follows that hook to the actual template file that gets used — its name, path, type, and the preprocess functions tied to it.
- **`find_preprocess_chain`** lists those preprocess functions in the exact order they run, showing how the render array gets transformed on the way to the template.
- **`inspect_library_attachments`** checks what CSS/JS libraries and `drupalSettings` keys get attached along the way.

Finally, having walked each stage by hand, they ask for the whole journey condensed into one view:

- **`summarize_render_path`** produces a one-shot summary of the full render path for that node or block — theme hook, template, preprocess count, and attached libraries, all in a single answer.

By the end of this walk-through, every tool in the server has played its part, turning "how does this page get rendered?" from a mystery into a traceable, step-by-step story.

## Development

```bash
# Run smoke tests (no live site required — uses mock adapter)
php tests/run_smoke_tests.php

# Start server manually for stdio inspection
PROJECT_ROOT=/path/to/drupal php bin/server.php
```
