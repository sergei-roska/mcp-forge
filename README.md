# Drupal MCP Forge

A suite of **7 Model Context Protocol (MCP) servers** for Drupal 10/11 development, codebase analysis, debugging, operations, rendering, database diagnostics, and browser auditing. All servers are written in PHP, with drupal-browser utilizing a persistent Node.js/Playwright sidecar to execute browser auditing tasks.

---

## Architecture and Server Overview

The tools are divided into separate servers depending on their execution requirements:

| Server | Role | Target | Requires |
|:---|:---|:---|:---|
| **[drupal-static](drupal-static/README.md)** | Static Analysis | Codebase file scanning, PHP AST parsing, YAML routing/services discovery, staging config reading. | Files on disk only |
| **[drupal-config](drupal-config/README.md)** | Config Intelligence | Active/sync config, dependencies, owners, splits, recipes, drift, and deployment risk. | Drupal runtime via Drush + DB/files |
| **[drupal-content](drupal-content/README.md)** | Content Model | Entity types, bundles, fields, references, taxonomy, displays, revisions, translation, moderation, menus, permissions. | Drupal runtime via Drush + DB |
| **[drupal-ops](drupal-ops/README.md)** | Operations & Debug | Watchdog, queues, cron, caches, updates, health, modules, services, plugins, and routes. | Drupal runtime via Drush + DB |
| **[drupal-render](drupal-render/README.md)** | Rendering & Theming | Themes, render arrays, template suggestions, preprocess chains, libraries, blocks, and SDCs. | Drupal runtime via Drush + DB |
| **[drupal-db-ops](drupal-db-ops/README.md)** | Database-Only subset | SQL diagnostics and config drift checks through direct PDO; no Drupal kernel or Drush. | PHP + PDO + settings.php |
| **[drupal-browser](drupal-browser/README.md)** | Browser Auditing | Stateful Playwright sessions, screenshots, DOM excerpts, layout metrics, and page snapshots. | PHP + Node.js + Playwright |

---

## Installation

All servers are distributed as PHP packages via [Packagist](https://packagist.org/). You can install them in two ways:

### Option 1: Local Installation (Recommended)
Install the servers as development dependencies inside your specific Drupal project repository:
```bash
composer require --dev drupal-mcp/static drupal-mcp/config drupal-mcp/content drupal-mcp/ops drupal-mcp/render drupal-mcp/db-ops drupal-mcp/browser

# Required for drupal-browser after Composer installation:
cd vendor/drupal-mcp/browser
npm install
npx playwright install chromium
```

### Option 2: Global Installation
To install the servers globally on your local machine:
```bash
composer global require drupal-mcp/static drupal-mcp/config drupal-mcp/content drupal-mcp/ops drupal-mcp/render drupal-mcp/db-ops drupal-mcp/browser

# Required for drupal-browser after Composer installation:
cd ~/.composer/vendor/drupal-mcp/browser
npm install
npx playwright install chromium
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
    },
    "drupal-db-ops": {
      "command": "/absolute/path/to/project/vendor/bin/drupal-mcp-db-ops"
    },
    "drupal-browser": {
      "command": "/absolute/path/to/project/vendor/bin/drupal-mcp-browser",
      "env": {
        "ARTIFACTS_DIR": "/absolute/path/to/project/.artifacts/browser"
      }
    }
  }
}
```

### 2. Configuration for Global Installation
If the Composer global bin directory is in your system `$PATH`, configure the servers as commands. 

For Codex CLI, global PHP servers identify the target Drupal project from the MCP process working directory. Start Codex from the project root or any child directory; the location of the global Composer installation does not affect project detection:

```json
{
  "mcpServers": {
    "drupal-static": {
      "command": "drupal-mcp-static"
    },
    "drupal-ops": {
      "command": "drupal-mcp-ops"
    }
  }
}
```

Cursor may start a global MCP server outside the target project. In that case, select the project explicitly with `--project-root`:

```json
{
  "mcpServers": {
    "drupal-static": {
      "command": "drupal-mcp-static",
      "args": ["--project-root=/absolute/path/to/project"]
    }
  }
}
```

For the six PHP servers, root resolution is lazy and fully automatic: the server always starts, and on the first tool call the root is resolved via PROJECT_ROOT env, --project-root, the local vendor installation path, CWD ancestry, and finally the MCP client's workspace roots (roots/list) — the last covers IDE clients such as Cursor and VS Code that spawn MCP servers from the home directory. DRUPAL_ROOT is inferred from web/core, docroot/core, or the project root. Drush-backed servers also accept DRUSH_OPTIONS_URI or DRUSH_URI. drupal-browser is independent of project-root detection and uses ARTIFACTS_DIR for screenshots.

See each package README for the exact tool inputs, outputs, runtime prerequisites, and examples.

---

## Local Workspace and Development

To contribute or run tests locally inside this workspace:

1. Install dependencies for each package:
   ```bash
   for dir in drupal-* shared-args; do
     if [ -f "$dir/composer.json" ]; then
       echo "Installing PHP dependencies for $dir..."
       composer install -d "$dir"
     fi
     if [ -f "$dir/package.json" ]; then
       echo "Installing Node dependencies for $dir..."
       (cd "$dir" && npm install)
     fi
   done
   ```
2. The package [shared-args](shared-args) is a local dependency linked in each server's `composer.json` using a path repository.
3. Smoke tests are provided in the `tests/` folder of each server. You can run them individually from the root workspace directory:
   ```bash
   php drupal-static/tests/run_smoke_tests.php
   php drupal-config/tests/Smoke/run_tests.php
   php drupal-db-ops/tests/run_smoke_tests.php
   php drupal-ops/tests/run_smoke_tests.php
   php drupal-content/tests/run_smoke_tests.php
   php drupal-render/tests/run_smoke_tests.php
   php drupal-browser/tests/run_smoke_tests.php
   ```

   The browser smoke test uses a mock adapter and does not require Chromium. Live browser operation still requires the Node.js and Playwright setup described above.
   Or run the unit tests for the shared component:
   ```bash
   php shared-args/tests/run_tests.php
   ```
