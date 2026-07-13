# drupal-browser

Read-only MCP server for inspecting live web pages through Playwright. It manages a persistent Node.js sidecar and exposes stateful browser sessions for screenshots, DOM inspection, layout diagnostics, and bounded page snapshots. It does not bootstrap Drupal and does not require a Drupal project or database.

## Requirements and installation

- PHP 8.1 or newer.
- Node.js 18 or newer on PATH.
- Chromium installed for Playwright.
- Composer dependencies and network access to the inspected URL.

Local installation:

~~~bash
composer require --dev drupal-mcp/browser
cd vendor/drupal-mcp/browser
npm install
npx playwright install chromium
~~~

Global installation:

~~~bash
composer global require drupal-mcp/browser
cd ~/.composer/vendor/drupal-mcp/browser
npm install
npx playwright install chromium
~~~

## Configuration

The only server-specific variable is ARTIFACTS_DIR. It is optional and defaults to the package artifacts directory. PROJECT_ROOT and DRUPAL_ROOT are not used.

~~~json
{
  "mcpServers": {
    "drupal-browser": {
      "command": "/absolute/path/to/project/vendor/bin/drupal-mcp-browser",
      "env": {
        "ARTIFACTS_DIR": "/absolute/path/to/project/.artifacts/browser"
      }
    }
  }
}
~~~

The global command is drupal-mcp-browser. Set ARTIFACTS_DIR when screenshots must be written outside the package directory.

## Tools

All tools return the standard envelope: ok, summary, data, counts, meta, and errors. Successful calls report meta.execution as playwright.

### open_page_session

Opens an absolute URL and keeps the Playwright page available.

Input: url (string), optional wait_until (load, domcontentloaded, networkidle, or commit), width (integer), and height (integer).

Output data contains a session_id and navigation information.

### capture_full_page_screenshot

Input: session_id (string). Captures the complete scrollable page and returns the saved artifact path.

### capture_viewport_screenshot

Input: session_id (string). Captures only the current viewport and returns the saved artifact path.

### capture_region_screenshot

Input: session_id, optional selector, or x, y, width, and height coordinates. A selector takes precedence over the rectangle. Returns the saved path and region metadata.

### inspect_dom_excerpt

Input: session_id, selector, optional max_chars, and optional include_outer_html. Returns innerHTML by default, or outerHTML when requested.

### inspect_layout

Input: session_id and selectors (array of CSS selectors). Returns geometry and computed CSS for each selector.

### capture_page_snapshot

Input: session_id and optional max_nodes. Returns a bounded DOM outline with tags, IDs, classes, and text previews.

### close_page_session

Input: session_id. Closes the page and releases its Playwright resources.

## Example workflow

~~~text
open_page_session(url="https://example.com")
capture_page_snapshot(session_id="returned-session-id", max_nodes=100)
inspect_layout(session_id="returned-session-id", selectors=["main", "h1"])
capture_full_page_screenshot(session_id="returned-session-id")
close_page_session(session_id="returned-session-id")
~~~

## Development

~~~bash
php tests/run_smoke_tests.php
php bin/server.php
~~~
