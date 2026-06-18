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

```bash
cd drupal-render
composer install
```

## MCP client configuration

```json
{
  "mcpServers": {
    "drupal-render": {
      "command": "php",
      "args": ["/path/to/mcp-forge/drupal-render/bin/server.php"],
      "env": {
        "PROJECT_ROOT": "/path/to/your/drupal/project",
        "DRUPAL_ROOT": "/path/to/your/drupal/project/web",
        "DRUSH_OPTIONS_URI": "http://your-site.ddev.site"
      }
    }
  }
}
```

## Environment variables

| Variable | Required | Description |
|----------|----------|-------------|
| `PROJECT_ROOT` | Yes | Absolute path to the project repository root. |
| `DRUPAL_ROOT` | No | Absolute path to the Drupal web root (where `index.php` and `core/` live). Auto-detected from `web/` or `docroot/` inside `PROJECT_ROOT` if omitted. |
| `DRUSH_OPTIONS_URI` / `DRUSH_URI` | No | Site URI — required for multisite setups or when Drush needs an explicit host to bootstrap. |

## Activation model

`drupal-render` is a runtime server (MCP #5). Enable it alongside `drupal-static` (MCP #1) for theme/render debugging. `inspect_themes` is relocated from `drupal-runtime-inspect` and complements `inspect_theme_state`.

## Development

```bash
# Run smoke tests (no live site required — uses mock adapter)
php tests/run_smoke_tests.php

# Start server manually for stdio inspection
PROJECT_ROOT=/path/to/drupal php bin/server.php
```
