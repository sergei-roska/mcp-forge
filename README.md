# Drupal MCP Forge

A comprehensive suite of **7 Model Context Protocol (MCP) servers** tailored for Drupal 10/11 development, codebase analysis, debugging, and system administration. These servers allow AI agents (like Claude Desktop, Cursor, Gemini, etc.) to introspect your codebase, query live configuration, view watchdog logs, and interact with the site's rendering and content models.

---

## Architecture and Server Overview

The tools are divided into separate servers depending on their execution requirements:

| Server | Role | Target | Requires |
|:---|:---|:---|:---|
| **[drupal-static](drupal-static/README.md)** | Static Analysis | Codebase file scanning, PHP AST parsing, YAML routing/services discovery, staging config reading. | Files on disk only |
| **[drupal-config](drupal-config/README.md)** | Config Intelligence | Live config inspections, drift detection between database and files, recipe/split state, deploy risks. | Live Drupal Kernel + DB |
| **[drupal-content](drupal-content/README.md)** | Content Model | Content types, media types, fields usage, entity reference graphs, workflows, menus, permissions. | Live Drupal Kernel + DB |
| **[drupal-ops](drupal-ops/README.md)** | Operations & Debug | Watchdog log queries, queue states, DI service container, active routes, health diagnostics, cron state. | Live Drupal Kernel + DB |
| **[drupal-render](drupal-render/README.md)** | Rendering & Theming | Render arrays, Single Directory Components (SDC), active theme properties, template suggestions/resolution. | Live Drupal Kernel + DB |
| **[drupal-db-ops](drupal-db-ops/README.md)** | Database-Only subset | Lightweight diagnostics (logs, queues, caches, update states) operating via direct SQL queries. | DB connection only (No Kernel) |
| **[drupal-browser](drupal-browser/README.md)** | Browser Auditing | Opening live page sessions, capturing full-page/region screenshots, DOM and layout structural audit. | Node.js + Playwright |

---

## Installation

All servers are distributed as PHP packages via [Packagist](https://packagist.org/). You can install them in two ways:

### Option 1: Local Installation (Recommended)
Install the servers as development dependencies inside your specific Drupal project repository:
```bash
composer require --dev drupal-mcp/static drupal-mcp/config drupal-mcp/content drupal-mcp/ops drupal-mcp/render drupal-mcp/db-ops drupal-mcp/browser
```

### Option 2: Global Installation
To install the servers globally on your local machine:
```bash
composer global require drupal-mcp/static drupal-mcp/config drupal-mcp/content drupal-mcp/ops drupal-mcp/render drupal-mcp/db-ops drupal-mcp/browser
```

---

## Configuration

To connect the servers to your MCP client (e.g., Claude Desktop, Cursor, Gemini Code Assist), register them using the appropriate binary paths.

### 1. Configuration for Local Installation (Recommended)
Locally installed servers can auto-detect the project root directory. Use the executable from your project's `vendor/bin` directory:

```json
{
  "mcpServers": {
    "drupal-static": {
      "command": "/absolute/path/to/project/vendor/bin/drupal-mcp-static"
    },
    "drupal-config": {
      "command": "/absolute/path/to/project/vendor/bin/drupal-mcp-config"
    },
    "drupal-content": {
      "command": "/absolute/path/to/project/vendor/bin/drupal-mcp-content"
    },
    "drupal-ops": {
      "command": "/absolute/path/to/project/vendor/bin/drupal-mcp-ops"
    },
    "drupal-render": {
      "command": "/absolute/path/to/project/vendor/bin/drupal-mcp-render"
    }
  }
}
```

### 2. Configuration for Global Installation
If the Composer global bin directory is in your system `$PATH`, configure the servers as commands. 

Global installations are zero-config if your MCP client executes the server with its working directory set to a folder inside the target Drupal project (e.g. Cursor or VS Code opened at the project root). If not, you must provide the project root using the `PROJECT_ROOT` environment variable or `--project-root` CLI argument:

```json
{
  "mcpServers": {
    "drupal-static": {
      "command": "drupal-mcp-static",
      "args": ["--project-root=/path/to/your/drupal/project"]
    },
    "drupal-ops": {
      "command": "drupal-mcp-ops",
      "env": {
        "PROJECT_ROOT": "/path/to/your/drupal/project"
      }
    }
  }
}
```

*For more details on server-specific configurations, prerequisites (like Node/Playwright for `drupal-browser`), and environment variables, please refer to the individual package READMEs linked above.*

---

## Local Workspace and Development

To contribute or run tests locally inside this workspace:

1. Install all dependencies from the root directory using composer:
   ```bash
   composer install
   ```
2. The package [shared-args](shared-args) is a local dependency linked in each server's `composer.json` using a path repository.
3. Smoke tests are provided in the `tests/` folder of each server. Run them using:
   ```bash
   php tests/run_smoke_tests.php
   ```
