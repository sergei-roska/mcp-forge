# drupal-static Tool Catalog & Reference

This document provides detailed specifications for all 12 static analysis tools available in the `drupal-static` MCP server.

## Overview

All tools run offline without bootstrapping PHP runtime, database connections, or Drush.
Parsing is performed using `nikic/php-parser` (v5.7), `symfony/yaml` (v8.1), and `symfony/finder` (v8.1).

---

## Tool Specifications

### 1. `list_custom_modules`
- **Inputs**: None
- **Output**: Array of custom module records (`name`, `path`, `info_file`, `dependencies`).
- **Use Case**: Initial discovery when entering a project to list all custom modules.

### 2. `find_hook_implementations`
- **Inputs**:
  - `hook_name` (string, required): Hook identifier without the `hook_` prefix (e.g. `node_insert`, `form_alter`).
  - `module` (string, optional): Restrict search to a specific custom module.
  - `limit` (int, optional): Max records to return (default: 20).
- **Output**: Function symbol names, file paths, line numbers, and module owners.

### 3. `find_service_definitions`
- **Inputs**:
  - `service_id` (string, optional): Exact or partial service ID.
  - `class_name` (string, optional): Class name associated with the service.
- **Output**: Service ID, class, tags, parameters, module owner, and `*.services.yml` path.

### 4. `find_event_subscribers`
- **Inputs**:
  - `event_name` (string, optional): Event name string (e.g. `kernel.request` or `EntityTypeEvents::CREATE`).
- **Output**: Subscriber class names, subscribed events, file paths, and module owners.

### 5. `find_plugin_classes`
- **Inputs**:
  - `plugin_type` (string, optional): e.g. `block`, `field_formatter`, `field_widget`, `views_field`, `rest_resource`.
  - `plugin_id` (string, optional): Specific plugin ID string.
- **Output**: Class names, plugin IDs, plugin types, file paths, and PHP Attributes/Annotations.

### 6. `find_form_classes`
- **Inputs**:
  - `class_name` (string, required): Partial or full form class name.
- **Output**: Matching form classes, base classes (`FormBase`, `ConfigFormBase`, `EntityForm`), file paths, and routing definitions referencing them.

### 7. `find_controller_handlers`
- **Inputs**:
  - `route_name` (string, optional): Route name.
  - `path` (string, optional): Route URL path pattern (e.g. `/admin/structure/types`).
- **Output**: Route definition mapped to controller method or form class.

### 8. `find_preprocess_functions`
- **Inputs**:
  - `hook` (string, optional): Preprocess target (e.g. `page`, `node`, `block`, `views_view`).
  - `theme` (string, optional): Restrict to specific theme/module.
- **Output**: Function name, file path, line number, theme/module owner.

### 9. `find_drush_commands`
- **Inputs**:
  - `command_name` (string, optional): Drush command name or alias.
- **Output**: Drush command names, provider classes, attributes/annotations, and file paths.

### 10. `trace_runtime_to_code`
- **Inputs**:
  - `domain` (string, required): One of `route`, `service`, `hook`, `preprocess`, `plugin`, `form_class`, `entity_bundle`.
  - `identifier` (string, required): Symbol or identifier to trace.
  - `secondary_identifier` (string, optional): Additional context (e.g. bundle name or hook target).
  - `limit` (int, optional): Default 5.
- **Output**: Ranked list of exact code locations (file path, line number, symbol type).

### 11. `summarize_code_inventory`
- **Inputs**: None
- **Output**: High-level narrative summary of custom code inventory (modules, routes, services count, key entry points).

### 12. `read_sync_config`
- **Inputs**:
  - `config_name` (string, optional): Exact config name (e.g. `system.site`).
  - `pattern` (string, optional): Glob pattern (e.g. `node.type.*`, `field.storage.*`).
  - `verbosity`: `minimal`, `normal`, `diagnostic`, or `raw`.
  - Shared args: `limit` (default 50), `offset`, `sort`, `query`, `max_chars`.
- **Output**: Parsed YAML data from `config/sync/*.yml`.
