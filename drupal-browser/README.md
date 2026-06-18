# Drupal Browser MCP Server (`drupal-browser`)

MCP server for browser-based page observation via Playwright. Exposes 8 stateful, session-based tools for opening pages, capturing screenshots, extracting DOM content, and inspecting layout — all without requiring Drupal to be running.

Uses a persistent Node.js Playwright sidecar managed over `proc_open` pipes. The PHP MCP server starts one Node.js child process and communicates with it via NDJSON over stdin/stdout for the server's lifetime.

## Tools

| Tool | Description |
|------|-------------|
| `open_page_session` | Open a browser session at a URL and return a session ID for subsequent tool calls. |
| `capture_full_page_screenshot` | Capture a full-page screenshot (entire scrolled height) and return the saved file path. |
| `capture_viewport_screenshot` | Capture a viewport-only screenshot and return the saved file path. |
| `capture_region_screenshot` | Capture a screenshot of a specific region by CSS selector or x/y/width/height coordinates. |
| `inspect_dom_excerpt` | Extract an HTML excerpt from a DOM element matched by a CSS selector. |
| `inspect_layout` | Inspect bounding box and computed CSS styles for a list of CSS selectors. |
| `capture_page_snapshot` | Capture a lightweight DOM snapshot: tag, id, classes, and text preview for each node. |
| `close_page_session` | Close a browser session and release its resources. |

## Installation

```bash
cd drupal-browser

# Install PHP dependencies
composer install

# Install Node.js dependencies
npm install

# Install Playwright browser (Chromium)
npx playwright install chromium
```

## MCP client configuration

```json
{
  "mcpServers": {
    "drupal-browser": {
      "command": "php",
      "args": ["/path/to/mcp-forge/drupal-browser/bin/server.php"],
      "env": {
        "ARTIFACTS_DIR": "/path/to/screenshots"
      }
    }
  }
}
```

### Environment variables

| Variable | Required | Description |
|----------|----------|-------------|
| `ARTIFACTS_DIR` | No | Directory where screenshots are saved. Defaults to `drupal-browser/artifacts/`. |

## Prerequisites

- **PHP** ≥ 8.1
- **Node.js** ≥ 18 — must be on `$PATH`
- **Playwright** — installed via `npm install` in `drupal-browser/`, then `npx playwright install chromium`

## Activation model

`drupal-browser` is always standalone (MCP #7) — orthogonal to all other servers. It does not require Drupal to be running.

## Development

```bash
# Run smoke tests (no live browser required — uses mock adapter)
php tests/run_smoke_tests.php

# Start server manually for stdio inspection
php bin/server.php
```
