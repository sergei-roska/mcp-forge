---
name: drupal-static-analysis
description: Perform rapid offline static analysis of a Drupal codebase using AST and YAML parsing without bootstrapping Drupal, connecting to a database, or running Drush. Use when locating hooks, services, plugins, preprocess functions, routes, forms, or reading sync configuration statically.
---

# Drupal Static Codebase Analysis

## Goal

Analyze custom modules, hooks, services, plugins, routes, forms, and preprocess functions statically and instantly without environment dependencies (no Lando/DB/Drush required).

## Activation Triggers

Activate this skill when:
- Finding where a Drupal hook (`hook_node_insert`, `hook_form_alter`) is implemented in custom code.
- Locating service definitions (`*.services.yml`) or event subscribers.
- Identifying plugin classes (`@Block`, `@FieldFormatter`, `@Filter`, etc.).
- Mapping routes to controller classes or form classes.
- Tracing runtime identifiers to code locations without bootstrapping the site.
- Reading `config/sync/*.yml` files statically.

## Tool Decision Matrix

| Task / Goal | Primary Tool (`drupal-static`) | Fallback / Reference |
|---|---|---|
| Overview of custom modules & routes | `summarize_code_inventory` or `list_custom_modules` | File search |
| Find hook implementations | `find_hook_implementations` | [tool-catalog.md](references/tool-catalog.md) |
| Find service or subscriber | `find_service_definitions` / `find_event_subscribers` | View `*.services.yml` |
| Find plugin class by type/ID | `find_plugin_classes` | Annotations / Attributes |
| Map route to Controller/Form | `find_controller_handlers` / `find_form_classes` | Inspect `*.routing.yml` |
| Trace any symbol to file | `trace_runtime_to_code` | Static lookup |
| Read YAML sync config | `read_sync_config` | View YML sync |

Detailed tool definitions: [references/tool-catalog.md](references/tool-catalog.md).

## Procedure

### 1. Initial Discovery (Fast Inventory)
Before deep-diving into code, run `summarize_code_inventory` or `list_custom_modules` to understand available custom modules and their capabilities.

### 2. Precise Symbol Lookup
Use specific `find_*` tools for targeted queries rather than broad file searches:
- **Hooks**: `find_hook_implementations(hook_name: "form_alter")` (omit `hook_` prefix).
- **Plugins**: `find_plugin_classes(plugin_type: "block")`.
- **Preprocess**: `find_preprocess_functions(hook: "node")`.

Sample payload templates: [examples/sample-tool-calls.json](examples/sample-tool-calls.json).

### 3. Trace Runtime Symbols to Source
When starting from a route name or entity bundle, use `trace_runtime_to_code`:
```json
{
  "domain": "route",
  "identifier": "entity.node.canonical",
  "limit": 5
}
```

## Constraints & Limitations

- **Static AST Only**: Tools analyze code via AST (nikic/php-parser) and Symfony YAML without executing PHP.
- **Hook Names**: `hook_name` parameter omits the leading `hook_` prefix.
- **Static Parser Blindspots**: For dynamic hooks, runtime service alters, or database state, see [references/ast-parser-limits.md](references/ast-parser-limits.md).
- **Validation Script**: Run `scripts/smoke-test-server.sh` to verify `drupal-static` MCP server functionality.
