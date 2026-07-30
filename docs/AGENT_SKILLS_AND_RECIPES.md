# Agent Skills & Recipes Specification

This document details the core agent skills and recipes designed for the **Drupal MCP Forge** ecosystem. These specifications provide step-by-step procedures and blast-radius safeguards for AI agents operating on Drupal 10/11 codebases using the 7 MCP servers (`drupal-static`, `drupal-config`, `drupal-content`, `drupal-ops`, `drupal-render`, `drupal-db-ops`, `drupal-browser`).

---

## 1. Core Agent Skills & Recipes

### 1.1 SDC Generator (Single Directory Components)
* **Goal**: End-to-end generation of Drupal Single Directory Components (SDC) conforming to modern Drupal 10/11 standards.
* **Target Artifacts**:
  * `[component-name].component.yml` (Metadata, slots, JSON Schema props)
  * `[component-name].twig` (Component template utilizing props and slots)
  * `[component-name].css` / `[component-name].js` (Scoped assets)
* **MCP Server Workflow**:
  1. **`drupal-render`**: Calls `inspect_sdc_components` to discover existing component structures, naming conventions, and theme Twig namespaces.
  2. **`drupal-browser`**: (Optional) Captures DOM excerpts or visual layout references if converting existing HTML/Figma previews into SDC.
  3. **Code Generation**: Builds valid JSON Schema prop definitions (types, titles, defaults, required fields) and Twig markup with proper `escape` and `component` filters.
* **Safety & Verification**: Validates schema syntax, ensures prop types map to valid Drupal rendering types, and verifies component availability in the theme registry.

### 1.2 Migration Helper (Drupal Migrate API)
* **Goal**: Automated generation of robust Migrate API YAML configurations and custom process plugins for complex legacy data imports.
* **Target Artifacts**:
  * `migrate_plus.migration.[migration_id].yml`
  * `src/Plugin/migrate/process/[PluginName].php`
* **MCP Server Workflow**:
  1. **`drupal-db-ops`**: Connects to source databases (or inspects raw SQL dump files) to analyze source tables, column data types, foreign keys, and value distributions.
  2. **`drupal-content`**: Calls `inspect_entity_types`, `inspect_bundles`, `inspect_fields`, and `inspect_reference_graph` to inspect target entity structures and field requirements.
  3. **Code Generation**: Generates migration definitions with proper `source`, `process` pipeline (stubs, entity lookups, default values), and `destination` settings.
* **Safety & Verification**: Cross-references source column data types with target field storage requirements to eliminate runtime migration failures.

### 1.3 Deprecation & Upgrade Assistant (Drupal 10 ➔ 11)
* **Goal**: Automated codebase scanning for deprecated APIs, functions, services, and hooks with auto-remediation for Drupal 11 readiness.
* **Target Artifacts**: Refactored PHP files, module `.info.yml` files, and `services.yml`.
* **MCP Server Workflow**:
  1. **`drupal-static`**: Uses `find_hook_implementations`, `find_service_definitions`, and AST scanning to detect deprecated calls.
  2. **Remediation**: Replaces deprecated function calls with modern service injections (`\Drupal::service()`), updates core class imports, and converts procedural hooks to Attribute-based event subscribers (`#[\Drupal\Core\Hook\Attribute\Hook]`).
* **Safety & Verification**: Runs static AST checks post-edit to verify method signatures, parameter types, and clean namespace resolution.

### 1.4 Hook Update & Database Safety (`hook_update_N` / `hook_post_update_NAME`)
* **Goal**: Safe creation and execution verification of database schema updates and bulk data migrations.
* **Target Artifacts**:
  * `[module].install` (`hook_update_N`)
  * `[module].post_update.php` (`hook_post_update_NAME`)
* **MCP Server Workflow**:
  1. **`drupal-db-ops`**: Performs direct PDO schema inspections to check current database tables, existing column names, indexes, and primary keys.
  2. **`drupal-config` / `drupal-content`**: Identifies active entity definition states and flags any schema drift between code definitions and database tables.
  3. **Code Generation**: Produces batch-ready, idempotent update functions using `EntityDefinitionUpdateManager` or batch array processing.
* **Safety & Verification**: Ensures all update functions are idempotent and use batch processing for operations exceeding memory/time limits.

---

## 2. Additional Recommended Agent Skills

### 2.1 Cacheability & Access Control Auditor (`cacheability-access-auditor`)
* **Why it's essential**: Missing cache contexts or cache tags on custom access handlers (`AccessResult`) or render arrays causes severe data leaks or site-wide cache invalidation failures.
* **MCP Server Workflow**:
  1. **`drupal-static`**: Scans custom `AccessResult` returns and render arrays for missing `addCacheContexts()`, `addCacheTags()`, or `setCacheMaxAge()` calls.
  2. **`drupal-render`**: Uses `inspect_render_array` to verify that custom Twig templates and preprocess chains bubble up cacheability metadata.
* **Safety & Verification**: Ensures every conditional access check explicitly attaches its dependency context.

### 2.2 EntityQuery & N+1 Performance Analyzer (`entity-query-optimizer`)
* **Why it's essential**: Developers frequently introduce `N+1` query loops or omit explicit `.accessCheck(TRUE/FALSE)` on EntityQueries.
* **MCP Server Workflow**:
  1. **`drupal-ops`**: Fetches active watchdog query logs and slow log traces.
  2. **`drupal-static`**: Scans PHP code for entity loads inside loops and flags missing `.accessCheck()` calls.
  3. **`drupal-db-ops`**: Runs `EXPLAIN` on underlying SQL queries to identify missing database indexes or inefficient joins.
  4. **Remediation**: Refactors loops to use batch entity loading (`loadMultiple()`) or targeted database queries (`db_select`).
