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
| `SERVER_NUM`      | `5` |
| `SERVER_NAME`     | `drupal-render` |
| `PACKAGE_NAME`    | `drupal-mcp/render` |
| `EXECUTION_MODEL` | `drush` |
| `NAMESPACE`       | `DrupalMcp\Render` |

---

## 1. Goal & scope

**Goal.** Deliver a working, installable MCP server `drupal-render` that exposes
exactly the tools listed for MCP #5 in `TOOLS_MANIFEST.md §1` — no
more, no fewer — over **stdio transport**, using the PHP MCP SDK
(`modelcontextprotocol/php-sdk`, PHP ≥ 8.1).

**In scope:** project scaffold, dependency wiring, the execution adapter for
`drush`, every tool handler, the shared response envelope, error
handling, the MCP client registration snippet, and a smoke test per tool.

**Out of scope:** modifying `/servers`; adding tools not in the manifest;
changing the architecture (`drupal_tools.md` is frozen); writing to the target
Drupal database (all tools are **read-only**).

**Definition of done:** §8 acceptance checklist passes.

---

## 2. Required inputs (gather before step 1)

The agent MUST have these resolved. If any is missing, STOP and emit
`ENV_NOT_READY` with the list of what's absent (see §7).

| Input | Needed by models | How to obtain | If absent |
|-------|------------------|---------------|-----------|
| `PROJECT_ROOT` — abs. path to the Drupal codebase | all | provided by caller / cwd | `ENV_NOT_READY` |
| `DRUPAL_ROOT` — web root (often `PROJECT_ROOT/web`) | all | detect `index.php` + `core/` | fall back to `PROJECT_ROOT` |
| Drush invocation | `drush` | §3.2 detection ladder | `DRUSH_NOT_FOUND` |

> **No discovery beyond this table.** Do not enumerate modules, query the DB, or
> boot the kernel to "learn" the site. Tools do that at call time, per request.

---

## 3. Step-by-step build algorithm

### Step 1 — Scaffold the project

```
drupal-render/
├── bin/server.php
├── src/
│   ├── Tools/
│   ├── Adapter/
│   └── Support/Envelope.php
├── tests/run_smoke_tests.php
├── composer.json
└── RUNBOOK.md
```

### Step 2 — Wire dependencies

- `mcp/sdk`, `drupal-mcp/shared-args`, `symfony/process`, `symfony/yaml`

### Step 3 — Execution adapter (`src/Adapter`)

Uses `DrushAdapter` (§3.2 detection ladder):
1. `lando drush` if `.lando.yml` in `PROJECT_ROOT`.
2. `ddev drush` if `.ddev/` in `PROJECT_ROOT`.
3. `PROJECT_ROOT/vendor/bin/drush`.
4. `drush` on `$PATH`.

PHP is injected via base64-encoded `drush php-eval` wrapper. Params injected via base64-encoded JSON. 30s timeout.

### Step 4 — Tools (`src/Tools`)

10 tools: `InspectThemeState`, `InspectTemplateSuggestions`, `TraceTemplateResolution`, `FindPreprocessChain`, `InspectRenderArray`, `InspectLibraryAttachments`, `InspectBlocksAndRegions`, `InspectSdcComponents`, `SummarizeRenderPath`, `InspectThemes`.

### Step 5 — Response envelope (`src/Support/Envelope.php`)

```json
{
  "ok": true,
  "summary": "human-readable one-liner",
  "data": [],
  "counts": { "returned": 0, "total": 0, "truncated": false },
  "meta": { "server": "drupal-render", "tool": "<name>", "execution": "drush", "elapsed_ms": 0 },
  "errors": []
}
```

### Step 6 — Register server (`bin/server.php`)

```php
$server = \Mcp\Server::builder()
    ->setServerInfo('drupal-render', '0.1.0')
    ->build();
$server->run();
```

### Step 7 — Smoke tests (`tests/run_smoke_tests.php`)

MockDrushAdapter overrides `evaluate()` to return fixture data. All 10 tools tested. Run:

```bash
php tests/run_smoke_tests.php
```

---

## 4. Per-step expected-output summary

| Step | Concrete artifact | Verifiable by |
|------|-------------------|---------------|
| 1 | project tree + composer.json | `ls`, `composer validate` |
| 2 | vendor/ populated | `composer install` exit 0 |
| 3 | `src/Adapter/DrushAdapter.php` | unit-level adapter test |
| 4 | `src/Tools/*.php` (10 files) | file count |
| 5 | `src/Support/Envelope.php` | envelope unit test |
| 6 | `bin/server.php` | `tools/list` JSON |
| 7 | green smoke suite | test runner exit 0 |

---

## 5. MCP client registration

```json
{
  "mcpServers": {
    "drupal-render": {
      "command": "php",
      "args": ["/abs/path/drupal-render/bin/server.php"],
      "env": {
        "PROJECT_ROOT": "/abs/path/to/drupal",
        "DRUPAL_ROOT": "/abs/path/to/drupal/web",
        "DRUSH_OPTIONS_URI": "http://your-site.ddev.site"
      }
    }
  }
}
```

---

## 6. Per-tool sub-runbook

10 tools implemented. Each:
1. Uses NOWDOC (`<<<'PHP'`) for all PHP strings.
2. Delegates to `DrushAdapter::evaluate()` with base64 param injection.
3. Wraps result in `Envelope::ok()` / `Envelope::error()`.
4. Never throws out of the handler.

---

## 7. Error handling (canonical taxonomy)

| Code | Trigger |
|------|---------|
| `ENV_NOT_READY` | `PROJECT_ROOT` missing at startup |
| `DRUPAL_BOOTSTRAP_FAILED` | drush exit ≠ 0 / no bootstrap |
| `UNEXPECTED_ERROR` | uncaught exception |

---

## 8. Acceptance checklist

- [ ] `composer validate` passes; `composer install` exit 0.
- [ ] `tools/list` returns exactly 10 tools for MCP #5.
- [ ] Every tool returns the §5 envelope; success and error paths both exercised.
- [ ] No tool performs a write to DB/filesystem (read-only).
- [ ] `inspect_themes` registers via `SharedArgsSchema::merge()`; other tools do not.
- [ ] `ENV_NOT_READY` fires cleanly when `PROJECT_ROOT` absent.
- [ ] Smoke suite green; one test per tool.
- [ ] MCP registration snippet (§5) emitted to the user with correct abs path.
- [ ] `RUNBOOK.md` in the project has all placeholders resolved.
