# AST Static Parser Limitations & Edge Cases

Understanding the boundaries of static analysis versus runtime execution in `drupal-static`.

## What `drupal-static` Can Resolve (AST / Static Analysis)

1. **Explicit Function & Method Names**: Standard hook functions (`mymodule_node_insert()`), preprocess functions (`mymodule_preprocess_node()`).
2. **YAML Service & Route Declarations**: Explicit `*.services.yml` and `*.routing.yml` definitions.
3. **PHP Attributes & Annotations**: `@Block`, `@FieldFormatter`, `@FieldWidget`, `@Filter`, `#[Drupal\Core\Block\Attribute\Block]`.
4. **Direct Form Classes**: Classes extending `FormBase`, `ConfigFormBase`, `EntityForm`.
5. **YAML Configuration**: Direct parsing of `config/sync/*.yml`.

## What `drupal-static` CANNOT Resolve (Static Analysis Blindspots)

1. **Dynamic Hook Names**: Hooks constructed via variable concatenation:
   ```php
   $hook = 'node_' . $op;
   module_invoke_all($hook);
   ```
2. **Runtime Container Manipulations**: Service alter hooks (`hook_service_provider_alter`) or dynamic service instantiation in PHP.
3. **Dynamic Route Callbacks**: Routes constructed dynamically via `RouteSubscriberBase` at runtime.
4. **Database State & Config Overrides**: Active database values, `$settings['config_overrides']` in `settings.php`.
5. **Theme Inheritance Chain**: Actual active theme overrides resolved by Drupal's active theme manager at runtime.

## When to Switch to Runtime Tools (`drupal-ops` / `drupal-config`)

- If a hook or route is generated dynamically, switch to runtime inspection (`drupal-ops`).
- If you need active config values modified by `settings.local.php` or DB overrides, use `drupal-config`.
- If you need rendered HTML or block output, use `drupal-render` or `drupal-browser`.
