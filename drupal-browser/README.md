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

You can install this package in two ways:

### Option 1: Global Installation
To use this server globally across multiple projects:
```bash
composer global require drupal-mcp/browser

# Navigate to the global package directory to install Playwright
cd ~/.composer/vendor/drupal-mcp/browser
npm install
npx playwright install chromium
```

### Option 2: Local Installation (Development Dependency)
To install it as a development dependency inside your specific Drupal project:
```bash
composer require --dev drupal-mcp/browser

# Navigate to the package directory to install Playwright
cd vendor/drupal-mcp/browser
npm install
npx playwright install chromium
```

## MCP Client Configuration

To connect this server to your MCP client (e.g., Claude Desktop, Cursor, Gemini Code Assist), add the corresponding configuration depending on your installation method:

### Option 1: If Installed Globally
If your global composer bin directory is in your `$PATH`, you can use the global executable:
```json
{
  "mcpServers": {
    "drupal-browser": {
      "command": "drupal-mcp-browser",
      "env": {
        "ARTIFACTS_DIR": "/path/to/screenshots"
      }
    }
  }
}
```
*(If the global bin path is not in your `$PATH`, use `/absolute/path/to/home/.composer/vendor/bin/drupal-mcp-browser` as the command).*

### Option 2: If Installed Locally inside a Project
Use the binary located in your project's `vendor/bin` directory. This is the recommended option as the server will automatically detect the `PROJECT_ROOT` based on its location:
```json
{
  "mcpServers": {
    "drupal-browser": {
      "command": "/absolute/path/to/your-project/vendor/bin/drupal-mcp-browser",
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
| `ARTIFACTS_DIR` | No | Directory where screenshots are saved. Defaults to `drupal-browser/artifacts/` (or `vendor/drupal-mcp/browser/artifacts/` when installed locally). |

## Prerequisites

- **PHP** ≥ 8.1
- **Node.js** ≥ 18 — must be on `$PATH`
- **Playwright** — installed via `npm install` in `drupal-browser/`, then `npx playwright install chromium`

## Activation model

`drupal-browser` is always standalone (MCP #7) — orthogonal to all other servers. It does not require Drupal to be running.

## A guided walkthrough

Imagine a curious visitor who has just connected `drupal-browser` to their MCP client and wants to see what it can actually do — not to break anything, but to discover the toolkit's reach.

They start by pointing the server at a live page:

- **`open_page_session`** opens a browser session against the URL and hands back a session ID. This ID is the thread that ties every following step together.

Wanting to see the whole page at a glance, they reach for the screenshot tools one by one, learning what each is best for:

- **`capture_full_page_screenshot`** scrolls through the entire page height and returns one continuous image — useful for reviewing a long article or landing page top to bottom.
- **`capture_viewport_screenshot`** instead captures only what's visible on screen right now, mirroring exactly what a real visitor sees before scrolling.
- **`capture_region_screenshot`** zooms in further, isolating a single element — a hero banner, a form, a navigation bar — by CSS selector or by coordinates, for a tight, focused look.

Curious about what's actually inside the markup behind those pixels, they dig into the DOM itself:

- **`inspect_dom_excerpt`** pulls the raw HTML for a chosen element, revealing the structure a screenshot alone can't show.
- **`inspect_layout`** goes a layer deeper, reporting bounding boxes and computed CSS for a list of selectors — answering questions like "why is this element positioned there?" or "what font and spacing is actually being applied?"
- **`capture_page_snapshot`** steps back out to a bird's-eye view: a lightweight map of tags, ids, classes, and text previews across the whole page, ideal for getting oriented before diving into any one element.

Having explored screenshots, markup, and layout, the visitor wraps up the session cleanly:

- **`close_page_session`** releases the browser resources tied to that session ID, leaving nothing running in the background.

By the end of this walk-through, every tool in the server has been exercised at least once — not to hunt for defects, but to trace a natural path from "open a page" to "see it," "understand it," and "put it away," showing off the breadth of what a single Playwright-backed session can offer.

## Development

```bash
# Run smoke tests (no live browser required — uses mock adapter)
php tests/run_smoke_tests.php

# Start server manually for stdio inspection
php bin/server.php
```
