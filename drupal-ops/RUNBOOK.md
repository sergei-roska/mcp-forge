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
| `SERVER_NUM`      | `4` |
| `SERVER_NAME`     | `drupal-ops` |
| `PACKAGE_NAME`    | `drupal-mcp/ops` |
| `EXECUTION_MODEL` | `drush` |
| `NAMESPACE`       | `DrupalMcp\Ops` |

---

## 1. Goal & scope

**Goal.** Deliver a working, installable MCP server `drupal-ops` that exposes
exactly the tools listed for MCP #`4` in `TOOLS_MANIFEST.md §1` — no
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

Each step states: **Action · Inputs · Expected result · On error**.

### Step 1 — Scaffold the project
- **Action:** create the layout below; `composer init` with `name: drupal-mcp/ops`.
  ```
  drupal-ops/
  ├── bin/server.php            # stdio entrypoint
  ├── src/
  │   ├── Tools/                # one class per tool (PascalCase of tool name)
  │   ├── Adapter/              # execution adapter (DrushAdapter)
  │   └── Support/Envelope.php  # response envelope
  ├── tests/run_smoke_tests.php
  ├── composer.json
  └── RUNBOOK.md                # this file
  ```
- **Inputs:** `drupal-mcp/ops`, `DrupalMcp\Ops`.
- **Expected result:** directories exist; `composer.json` autoloads `DrupalMcp\\Ops\\` → `src/`.
- **On error:** filesystem write failure → abort, report path + errno.

### Step 2 — Wire dependencies
- **Action:** `composer require` for `drush` execution model:
  - `modelcontextprotocol/php-sdk`, `drupal-mcp/shared-args`, `symfony/yaml`, `symfony/process`.
- **Expected result:** `composer install` exits 0; `vendor/autoload.php` present.
- **On error:** version conflict → pin to PHP 8.1-compatible ranges.

### Step 3 — Implement the execution adapter (`src/Adapter`)

#### DrushAdapter
- **Detection ladder** (first hit wins), executed once and cached:
  1. `lando drush` if `.lando.yml` in `PROJECT_ROOT`.
  2. `ddev drush` if `.ddev/` in `PROJECT_ROOT`.
  3. `PROJECT_ROOT/vendor/bin/drush`.
  4. `drush` on `$PATH`.
- **Call convention:** run read-only PHP via `drush php-eval '<expr>'`.
  The expression MUST `echo json_encode($result)` and nothing else. Adapter parses stdout as JSON.
- **Params injection:** params are base64-encoded JSON, injected at the top of the wrapper
  as `$params = json_decode(base64_decode('...'), true);`.
- **Hardening:** 30s default timeout (`symfony/process`); capture stderr separately;
  reject if exit code ≠ 0 → map to `DRUSH_NOT_FOUND` / `DRUPAL_BOOTSTRAP_FAILED`.

### Step 4 — Tools (`src/Tools`)

14 tools total:

| Tool | Class | Shared Args |
|------|-------|-------------|
| `debug_watchdog` | `DebugWatchdog` | No |
| `debug_queue_state` | `DebugQueueState` | No |
| `debug_cron_state` | `DebugCronState` | No |
| `debug_cache_state` | `DebugCacheState` | No |
| `debug_update_state` | `DebugUpdateState` | No |
| `debug_environment_summary` | `DebugEnvironmentSummary` | No |
| `debug_state_system` | `DebugStateSystem` | No |
| `debug_runtime_health` | `DebugRuntimeHealth` | No |
| `debug_failed_operations` | `DebugFailedOperations` | No |
| `inspect_modules` | `InspectModules` | **Yes** |
| `inspect_services` | `InspectServices` | No |
| `inspect_plugins` | `InspectPlugins` | **Yes** |
| `inspect_routes` | `InspectRoutes` | No |
| `search_runtime_objects` | `SearchRuntimeObjects` | No |

### Step 5 — Response envelope (`src/Support/Envelope.php`)
Every tool returns its payload wrapped by `Envelope::ok()` / `Envelope::error()`. Shape:
```json
{
  "ok": true,
  "summary": "human-readable one-liner",
  "data": [],
  "counts": { "returned": 0, "total": 0, "truncated": false },
  "meta": { "server": "drupal-ops", "tool": "<name>", "execution": "drush", "elapsed_ms": 0 },
  "errors": []
}
```

### Step 6 — Register server & build entrypoint (`bin/server.php`)
```php
$server = \Mcp\Server::builder()
    ->setServerInfo('drupal-ops', '0.1.0')
    // one ->addTool(...) per tool
    ->build();
$server->run(); // stdio transport (default)
```

### Step 7 — Smoke tests (`tests/run_smoke_tests.php`)
Per tool, one test invoking the handler with minimal valid args and asserting the
envelope shape + `ok:true` against a `MockDrushAdapter`. All 14 tests run and
report PASS/FAIL.

---

## 4. Per-step expected-output summary

| Step | Concrete artifact | Verifiable by |
|------|-------------------|---------------|
| 1 | project tree + composer.json | `ls`, `composer validate` |
| 2 | vendor/ populated | `composer install` exit 0 |
| 3 | `src/Adapter/DrushAdapter.php` | unit-level adapter test |
| 4 | `src/Tools/*.php` (14 files) | file count |
| 5 | `src/Support/Envelope.php` | envelope unit test |
| 6 | `bin/server.php` | `tools/list` JSON |
| 7 | green smoke suite | test runner exit 0 |

---

## 5. MCP client registration

```json
{
  "mcpServers": {
    "drupal-ops": {
      "command": "php",
      "args": ["/abs/path/drupal-ops/bin/server.php"],
      "env": { "PROJECT_ROOT": "/abs/path/to/drupal" }
    }
  }
}
```

---

## 6. Per-tool sub-runbook (apply once per tool in §3 Step 4)

1. **Read the spec** for the tool in `drupal_tools.md`.
2. **Create** `src/Tools/<PascalName>.php` implementing the SDK tool handler.
3. **Declare the input schema:**
   - Tools marked with shared args: register via `inputSchema: SharedArgsSchema::merge([])`.
   - Otherwise: declare only the tool-specific arguments.
4. **Implement logic** by delegating to the DrushAdapter. Read-only always.
5. **Apply noise/verbosity controls** when the tool supports shared args.
6. **Wrap** the result in `Envelope::ok(summary, data, counts)`.
7. **Map failures** to §7 codes via `Envelope::error()`. Never throw out of the handler.
8. **Add** one smoke test in `tests/run_smoke_tests.php`.

---

## 7. Error handling & edge cases (canonical taxonomy)

Every server uses these codes. Each error carries `{code, message, hint}`.

| Code | Trigger | Handler response | `hint` to surface |
|------|---------|------------------|-------------------|
| `ENV_NOT_READY` | required input from §2 missing | refuse at startup or call time | list what's missing |
| `DRUSH_NOT_FOUND` | detection ladder exhausted | `ok:false` | "enable a runtime server or use drupal-db-ops" |
| `DRUPAL_BOOTSTRAP_FAILED` | drush exit≠0 / no bootstrap | `ok:false` | include drush stderr tail |
| `INVALID_ARGUMENT` | schema-valid but semantically bad | `ok:false` | name the bad arg |
| `NOT_FOUND` | target absent | `ok:true`, empty `data`, `counts.total:0` | not an error if legitimately empty |
| `TIMEOUT` | adapter exceeds budget | `ok:false` | suggest narrower `filters`/`limit` |
| `PAYLOAD_TRUNCATED` | output > `max_chars` | `ok:true`, `counts.truncated:true` | suggest pagination |
| `UNEXPECTED_ERROR` | uncaught exception | `ok:false` | check server logs |

---

## 8. Acceptance checklist (Definition of Done)

- [ ] `composer validate` passes; `composer install` exit 0.
- [ ] `tools/list` returns EXACTLY 14 tools for MCP #4.
- [ ] Every tool returns the §5 envelope; success and error paths both exercised.
- [ ] No tool performs a write to DB/filesystem (read-only proven by review).
- [ ] Shared-args tools (`inspect_modules`, `inspect_plugins`) register via `SharedArgsSchema::merge()`.
- [ ] Error taxonomy (§7) wired; `ENV_NOT_READY` fires cleanly when inputs absent.
- [ ] Smoke suite green; one test per tool (14 tests).
- [ ] MCP registration snippet (§5) emitted to the user with correct abs path.
- [ ] `RUNBOOK.md` in the project has all placeholders resolved.
