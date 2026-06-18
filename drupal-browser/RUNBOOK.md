# Drupal MCP v2 — Server Build Runbook

> **Audience:** an AI agent implementing ONE MCP server end-to-end.
> **Promise:** this runbook is self-contained. Every decision an agent would
> otherwise discover by scanning code or sampling data is pre-resolved here or in
> `TOOLS_MANIFEST.md`. Do NOT explore `/servers` (read-only legacy reference) and
> do NOT sample the target Drupal site to "figure out how it works" — follow the steps.

---

## 0. Fill-in placeholders

| Placeholder | Value |
|-------------|-------|
| `SERVER_NUM`      | `7` |
| `SERVER_NAME`     | `drupal-browser` |
| `PACKAGE_NAME`    | `drupal-mcp/browser` |
| `EXECUTION_MODEL` | `playwright` |
| `NAMESPACE`       | `DrupalMcp\Browser` |

---

## 1. Goal & scope

**Goal.** Deliver a working, installable MCP server `drupal-browser` that exposes
exactly the 8 tools listed for MCP #7 — no more, no fewer — over **stdio transport**,
using the PHP MCP SDK (`modelcontextprotocol/php-sdk`, PHP ≥ 8.1).

**In scope:** project scaffold, dependency wiring, the Node.js Playwright sidecar,
the PHP `BrowserAdapter` managing the sidecar over `proc_open` pipes, every tool
handler, the shared response envelope, error handling, the MCP client registration
snippet, and a smoke test per tool.

**Out of scope:** modifying `/servers`; adding tools not in the manifest;
changing the architecture; writing to the target Drupal database (all tools are
**read-only observation**).

**Activation model:** `drupal-browser` is always standalone (MCP #7) — orthogonal
to all other servers. It does not require Drupal to be running.

**Definition of done:** §8 acceptance checklist passes.

---

## 2. Required inputs (gather before step 1)

The agent MUST have these resolved. If any is missing, STOP and emit
`ENV_NOT_READY` with the list of what's absent (see §7).

| Input | Needed by | How to obtain | If absent |
|-------|-----------|---------------|-----------|
| `node` on `$PATH` ≥ 18 | sidecar launch | `node --version` | `ENV_NOT_READY` |
| Playwright installed (`node_modules/playwright`) | sidecar | `npm install` in project root | `ENV_NOT_READY` |
| Chromium browser binary | sidecar | `npx playwright install chromium` | runtime error at `open_session` |

> **No Drupal required.** The browser server operates entirely independently of
> any Drupal installation.

---

## 3. Step-by-step build algorithm

Each step states: **Action · Inputs · Expected result · On error**.

### Step 1 — Scaffold the project

- **Action:** create the layout below.
  ```
  drupal-browser/
  ├── bin/
  │   ├── server.php          # PHP MCP stdio entrypoint
  │   └── sidecar.js          # Node.js Playwright sidecar (NDJSON protocol)
  ├── package.json            # Node deps: playwright
  ├── composer.json           # PHP deps: mcp/sdk, shared-args, symfony/process, symfony/yaml
  ├── src/
  │   ├── Adapter/
  │   │   ├── AdapterException.php
  │   │   └── BrowserAdapter.php
  │   ├── Support/
  │   │   └── Envelope.php
  │   └── Tools/              # one class per tool (8 files)
  ├── tests/
  │   └── run_smoke_tests.php
  ├── README.md
  └── RUNBOOK.md
  ```
- **Expected result:** directories exist; `composer.json` autoloads `DrupalMcp\\Browser\\` → `src/`.
- **On error:** filesystem write failure → abort, report path + errno.

### Step 2 — Wire dependencies

- **PHP (`composer install`):** `mcp/sdk`, `drupal-mcp/shared-args`, `symfony/process`, `symfony/yaml`.
- **Node (`npm install`):** `playwright` ^1.40.0.
- **Expected result:** `vendor/autoload.php` present; `node_modules/playwright` present.
- **On error:** version conflict → pin to PHP 8.1-compatible ranges.

### Step 3 — Implement the sidecar (`bin/sidecar.js`)

Node.js process. Reads NDJSON from stdin, writes NDJSON responses to stdout.
Manages browser sessions in a `Map`. Sessions survive across multiple commands
within one process lifetime.

**NDJSON protocol:**
- Input:  `{"id": "<uuid>", "action": "<action>", "params": {...}}\n`
- Output: `{"id": "<uuid>", "ok": true, "data": {...}}\n`
  or:     `{"id": "<uuid>", "ok": false, "error": "<message>"}\n`

**Actions:** `open_session`, `screenshot_full`, `screenshot_viewport`,
`screenshot_region`, `dom_excerpt`, `inspect_layout`, `page_snapshot`, `close_session`.

### Step 4 — Implement the PHP adapter (`src/Adapter/BrowserAdapter.php`)

- **Startup:** lazy — sidecar starts on first `command()` call, not in `__construct`.
- **`__construct`:** only validates `sidecarPath` exists via `file_exists()`.
- **`ensureSidecar()`:** checks `node --version` on PATH; starts sidecar with `proc_open`;
  sets stdout non-blocking for `stream_select`.
- **`command()`:** writes NDJSON line, waits with `stream_select` deadline loop,
  reads response line, matches by `id`, returns `data` array or throws `AdapterException`.
- **`cleanup()`:** closes all pipes, calls `proc_close`.
- **Env filtering:** strip numeric keys from `$_SERVER` before passing to `proc_open`.

### Step 5 — Tools (`src/Tools`)

8 tools total — all stateful, all require a `session_id` except `OpenPageSession`:

| Tool | Class | Sidecar action |
|------|-------|----------------|
| `open_page_session` | `OpenPageSession` | `open_session` |
| `capture_full_page_screenshot` | `CaptureFullPageScreenshot` | `screenshot_full` |
| `capture_viewport_screenshot` | `CaptureViewportScreenshot` | `screenshot_viewport` |
| `capture_region_screenshot` | `CaptureRegionScreenshot` | `screenshot_region` |
| `inspect_dom_excerpt` | `InspectDomExcerpt` | `dom_excerpt` |
| `inspect_layout` | `InspectLayout` | `inspect_layout` |
| `capture_page_snapshot` | `CapturePageSnapshot` | `page_snapshot` |
| `close_page_session` | `ClosePageSession` | `close_session` |

None use `SharedArgsSchema`.

### Step 6 — Response envelope (`src/Support/Envelope.php`)

Every tool returns its payload wrapped by `Envelope::ok()` / `Envelope::error()`. Shape:
```json
{
  "ok": true,
  "summary": "human-readable one-liner",
  "data": [],
  "counts": { "returned": 0, "total": 0, "truncated": false },
  "meta": { "server": "drupal-browser", "tool": "<name>", "execution": "playwright", "elapsed_ms": 0 },
  "errors": []
}
```

### Step 7 — Register server & build entrypoint (`bin/server.php`)

```php
$server = \Mcp\Server::builder()
    ->setServerInfo('drupal-browser', '0.1.0')
    // one ->addTool(...) per tool
    ->build();
$server->run(); // stdio transport (default)
```

### Step 8 — Smoke tests (`tests/run_smoke_tests.php`)

Per tool, one test invoking the handler with minimal valid args and asserting the
envelope shape + `ok:true` against a `MockBrowserAdapter`. Plus one NOT_FOUND test.
All 9 tests run and report PASS/FAIL.

The `MockBrowserAdapter` extends `BrowserAdapter`, overrides `__construct` to skip
the sidecar existence check, and overrides `command()` to return deterministic data.

---

## 4. Per-step expected-output summary

| Step | Concrete artifact | Verifiable by |
|------|-------------------|---------------|
| 1 | project tree + composer.json | `ls`, `composer validate` |
| 2 | vendor/ + node_modules/ | `composer install` / `npm install` exit 0 |
| 3 | `bin/sidecar.js` | `echo '{"id":"t","action":"open_session","params":{"url":"http://x"}}' \| node bin/sidecar.js` |
| 4 | `src/Adapter/BrowserAdapter.php` | adapter unit test |
| 5 | `src/Tools/*.php` (8 files) | file count |
| 6 | `src/Support/Envelope.php` | envelope unit test |
| 7 | `bin/server.php` | `tools/list` JSON |
| 8 | green smoke suite | `php tests/run_smoke_tests.php` exit 0 |

---

## 5. MCP client registration

```json
{
  "mcpServers": {
    "drupal-browser": {
      "command": "php",
      "args": ["/abs/path/drupal-browser/bin/server.php"],
      "env": {
        "ARTIFACTS_DIR": "/abs/path/to/screenshots"
      }
    }
  }
}
```

---

## 6. Per-tool sub-runbook (apply once per tool in §3 Step 5)

1. **Read the spec** for the tool in this runbook's §3 Step 5 table.
2. **Create** `src/Tools/<PascalName>.php` implementing the SDK tool handler.
3. **Declare the input schema** in `bin/server.php` — no `required: true` needed
   (SDK infers from PHP default values).
4. **Implement logic** by delegating to `BrowserAdapter::command()`. Read-only always.
5. **Wrap** the result in `Envelope::ok(summary, data, counts)`.
6. **Map failures** to §7 codes via `Envelope::error()`. Never throw out of the handler.
   Detect `AdapterException` with `str_contains($e->getMessage(), 'Session not found')`
   to return `NOT_FOUND` before the generic error handler.
7. **Add** one smoke test in `tests/run_smoke_tests.php`.

---

## 7. Error handling & edge cases (canonical taxonomy)

Every server uses these codes. Each error carries `{code, message, hint}`.

| Code | Trigger | Handler response | `hint` to surface |
|------|---------|------------------|-------------------|
| `ENV_NOT_READY` | `node` not on PATH / sidecar.js missing | refuse at startup or call time | "Ensure Node.js ≥18 and Playwright are installed" |
| `NOT_FOUND` | Session ID not in sidecar map | `ok:false` | "Create a session first with open_page_session" |
| `INVALID_ARGUMENT` | schema-valid but semantically bad | `ok:false` | name the bad arg |
| `TIMEOUT` | sidecar exceeds 30s budget | `ok:false` | suggest simpler page or increase timeout |
| `UNEXPECTED_ERROR` | uncaught exception | `ok:false` | check server logs |

---

## 8. Acceptance checklist (Definition of Done)

- [ ] `composer validate` passes; `composer install` exit 0.
- [ ] `npm install` exit 0; `node_modules/playwright` present.
- [ ] `tools/list` returns EXACTLY 8 tools for MCP #7.
- [ ] Every tool returns the §6 envelope; success and error paths both exercised.
- [ ] No tool performs a write to the observed page or any DB.
- [ ] `ENV_NOT_READY` fires cleanly when `node` is absent.
- [ ] `NOT_FOUND` fires for stale/bad session IDs.
- [ ] Smoke suite green; 9 tests (8 success + 1 NOT_FOUND).
- [ ] MCP registration snippet (§5) emitted with correct abs path.
- [ ] `RUNBOOK.md` in the project has all placeholders resolved.
