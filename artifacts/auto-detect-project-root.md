# Task Spec & AI Agent Runbook: Auto-detect PROJECT_ROOT and DRUPAL_ROOT

## Goal

Simplify the MCP client configuration by making `PROJECT_ROOT` and `DRUPAL_ROOT` optional wherever the project can be identified from the installation path or current working directory.

Currently, MCP servers require `PROJECT_ROOT` environment variable at startup, which forces users to define a verbose `"env"` block in their MCP client configuration (e.g., `claude_desktop_config.json`, Cursor, Gemini Code Assist settings). This runbook implements an automated resolution strategy.

Local, in-project installations should be zero-config because the project root is recoverable from the executable's installation path. Global installations can be zero-config only when the MCP client starts the process with a working directory inside the target project (or one of its descendants). Otherwise, `PROJECT_ROOT` or `--project-root` remains an explicit fallback and must not be presented as universally optional.

---

## Target Components

There are 6 PHP-based MCP servers in this suite that require root-resolution updates:

1. **drupal-static** — [drupal-static/bin/server.php](file:///home/sr/Projects/Workspace/mcp-forge/drupal-static/bin/server.php)
2. **drupal-config** — [drupal-config/bin/server.php](file:///home/sr/Projects/Workspace/mcp-forge/drupal-config/bin/server.php)
3. **drupal-content** — [drupal-content/bin/server.php](file:///home/sr/Projects/Workspace/mcp-forge/drupal-content/bin/server.php)
4. **drupal-ops** — [drupal-ops/bin/server.php](file:///home/sr/Projects/Workspace/mcp-forge/drupal-ops/bin/server.php)
5. **drupal-render** — [drupal-render/bin/server.php](file:///home/sr/Projects/Workspace/mcp-forge/drupal-render/bin/server.php)
6. **drupal-db-ops** — [drupal-db-ops/bin/server.php](file:///home/sr/Projects/Workspace/mcp-forge/drupal-db-ops/bin/server.php)

> [!NOTE]
> `drupal-browser` ([drupal-browser/bin/server.php](file:///home/sr/Projects/Workspace/mcp-forge/drupal-browser/bin/server.php)) runs Playwright standalone. It does not reference `PROJECT_ROOT` or `DRUPAL_ROOT` in its runtime PHP adapter, but its documentation should be aligned to remove mentions of project-root env requirements.

---

## Resolution Strategy Specification

Implement a shared PHP utility to resolve `PROJECT_ROOT` and `DRUPAL_ROOT` automatically based on the context.

### 1. `PROJECT_ROOT` Lookup Order
When started, each server must resolve the project root path using this priority list:

1. **Environment Variable**: `getenv('PROJECT_ROOT')` — serves as an explicit override.
2. **CLI Argument**: `--project-root=<path>` or `--project-root <path>` parsed from `$argv`.
3. **Install-Relative (Local Installs)**:
   - Check if the script's physical location (resolving symlinks via `__FILE__` or `__DIR__`) resides under a `vendor/` directory (e.g., `{project_root}/vendor/drupal-mcp/...`).
   - If `/vendor/` is present in the resolved directory path, extract the parent directory of `vendor/` and check if it is a valid Drupal project root.
4. **Current Working Directory (CWD - primarily global installs)**:
   - Retrieve `getcwd()`.
   - Walk up the directory hierarchy until the filesystem root and check if any ancestor directory matches the Drupal project criteria.
5. **Fallback / Fail Fast**:
   - If no project root can be resolved, output a clean `ENV_NOT_READY: PROJECT_ROOT could not be resolved.` error to `STDERR` and exit with code `1`.

### 2. Drupal Project Criteria
A directory path is verified as a valid Drupal project root if:
- It contains a `composer.json` file, **AND**
- It contains a `web/core`, `docroot/core`, or `core` directory.

The candidate path must be normalized with `realpath()` where possible. A candidate found by environment variable or CLI argument is still validated against these criteria; explicit input overrides the lookup order, but does not bypass validation.

### 3. `DRUPAL_ROOT` Lookup Order
Once `PROJECT_ROOT` is successfully resolved:
1. **Environment Variable**: `getenv('DRUPAL_ROOT')` — serves as an explicit override.
2. **Auto-Detection**:
   - If `{PROJECT_ROOT}/web/core` exists, `DRUPAL_ROOT` is `{PROJECT_ROOT}/web`.
   - If `{PROJECT_ROOT}/docroot/core` exists, `DRUPAL_ROOT` is `{PROJECT_ROOT}/docroot`.
   - Otherwise, `DRUPAL_ROOT` is `{PROJECT_ROOT}` itself.

If `DRUPAL_ROOT` is supplied explicitly, normalize it and fail with an `ENV_NOT_READY` error when it does not point to an existing directory. The resolver should return normalized absolute paths for both roots.

---

## Implementation Runbook for AI Agent

### Step 1: Create the Shared Resolver
Instead of duplicating the resolution code 6 times, implement a new class `ProjectRootResolver` within the existing shared library [shared-args](file:///home/sr/Projects/Workspace/mcp-forge/shared-args):
* Create a class `DrupalMcp\SharedArgs\ProjectRootResolver` in `shared-args/src/ProjectRootResolver.php`.
* Add public static methods:
  ```php
  public static function resolve(?array $argv = null, ?string $entryPoint = null): array
  public static function isDrupalProject(string $path): bool
  ```
  This method should return an array with resolved paths: `['project_root' => string, 'drupal_root' => string]`.
* Ensure it handles both Unix and Windows directory separators safely.
* Ensure symlinks are fully resolved when executing the install-relative lookup (use `realpath`).
* The server entry point must pass its own physical directory, e.g. `__DIR__`, as `$entryPoint`. Do not derive the install-relative candidate only from the resolver's `__DIR__`, because that points to the shared library and may be symlinked through Composer path repositories.
* For an entry point under `{project_root}/vendor/...`, extract the directory above the `vendor` segment and validate it. If the entry point is not under a `vendor` directory, continue with CWD detection.
* Parse both `--project-root=<path>` and `--project-root <path>`. Environment variables have priority over CLI arguments as specified above.

### Step 2: Wire the Resolver to Server Entry Points
Replace the environment validation code in each of the 6 server entry points (`*/bin/server.php`) with a call to the new resolver.

Example transition:
```diff
- $projectRoot = getenv('PROJECT_ROOT');
- $drupalRoot = getenv('DRUPAL_ROOT') ?: null;
- if (!$projectRoot) {
-     fwrite(STDERR, "ENV_NOT_READY: PROJECT_ROOT environment variable is required.\n");
-     exit(1);
- }
+ try {
+     $resolved = \DrupalMcp\SharedArgs\ProjectRootResolver::resolve($argv ?? null, __DIR__);
+     $projectRoot = $resolved['project_root'];
+     $drupalRoot = $resolved['drupal_root'];
+ } catch (\Exception $e) {
+     fwrite(STDERR, "ENV_NOT_READY: " . $e->getMessage() . "\n");
+     exit(1);
+ }
```

### Step 3: Implement Unit and Smoke Tests
Create tests to verify all resolution strategies and precedence rules:
1. **Env Override**: Setting `PROJECT_ROOT` env resolves correctly.
2. **CLI Override**: Passing `--project-root` argument resolves correctly.
3. **Precedence**: When both environment and CLI values are present, environment wins; invalid explicit values fail validation rather than silently falling through.
4. **CWD Walk-up**: Having mock project files in CWD or any ancestor up to the filesystem root resolves correctly.
5. **Install-relative**: Simulating an entry point under a mock `vendor` folder resolves correctly, including a symlinked entry point.
6. **DRUPAL_ROOT**: Explicit override, `web/core`, `docroot/core`, and project-root fallback are all covered.
7. **Fail-safe**: Running resolver inside an arbitrary folder without configuration fails with a clean exception.
8. **Windows paths**: Path normalization and vendor-segment detection work with both `/` and `\\` separators (where the test environment supports it).

Ensure tests are run and pass via `run_smoke_tests.php` or a dedicated test suite under [shared-args](file:///home/sr/Projects/Workspace/mcp-forge/shared-args).

### Step 4: Update Documentation
Update `README.md` files:
* Main suite [README.md](file:///home/sr/Projects/Workspace/mcp-forge/README.md)
* [drupal-static/README.md](file:///home/sr/Projects/Workspace/mcp-forge/drupal-static/README.md)
* [drupal-config/README.md](file:///home/sr/Projects/Workspace/mcp-forge/drupal-config/README.md)
* [drupal-content/README.md](file:///home/sr/Projects/Workspace/mcp-forge/drupal-content/README.md)
* [drupal-ops/README.md](file:///home/sr/Projects/Workspace/mcp-forge/drupal-ops/README.md)
* [drupal-render/README.md](file:///home/sr/Projects/Workspace/mcp-forge/drupal-render/README.md)
* [drupal-db-ops/README.md](file:///home/sr/Projects/Workspace/mcp-forge/drupal-db-ops/README.md)
* [drupal-browser/README.md](file:///home/sr/Projects/Workspace/mcp-forge/drupal-browser/README.md)

Adjust the MCP client configuration examples in these READMEs to reflect the simplified setup:
* Remove `"env": { "PROJECT_ROOT": ... }` blocks from local-installation examples.
* For global-installation examples, show the zero-config form only with an explicit project working directory when the MCP client supports it; otherwise retain a documented `PROJECT_ROOT` environment variable or `--project-root` argument fallback.
* State clearly that local installations are zero-config, while global installations are zero-config only when their process CWD is inside the intended Drupal project.
* Remove obsolete claims that `PROJECT_ROOT` is unconditionally required for all global installations, but retain the fallback documentation.
* For `drupal-config`, pass the resolver's `drupal_root` into its adapter just like the other five PHP servers.
