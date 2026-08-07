---
name: drupal-twig
description: Implement Twig template overrides, preprocess functions, asset libraries, block placement, and theme settings in Drupal themes and custom modules. Use when implementing render path fixes, authoring or modifying Twig templates (*.html.twig), template preprocess functions (hook_preprocess_HOOK), theme library definitions (*.libraries.yml), or theme configuration.
---

# Drupal Twig Implementation

## Goal

Implement clean, maintainable Twig template overrides, preprocess functions, library declarations, and theme configurations following Drupal rendering standards.

## Activation Triggers

Activate this skill when the task involves any of the following:

- implementing fixes handed off by `render-path-debugger`
- authoring or modifying Twig template files (`*.html.twig`)
- writing preprocess functions (`hook_preprocess_HOOK`) in `.theme` or `.module` files
- defining or updating asset libraries in `*.libraries.yml`
- modifying theme settings or template suggestions (`hook_theme_suggestions_HOOK_alter`)
- configuring block template or rendering behavior in themes

For SDC-specific component creation or composition under `components/`, use `drupal-sdc-workflow`.
For accessibility semantics and keyboard behavior inside templates, pair with `a11y-frontend-twig`.

## Scope and Status

- Scope: Drupal 10/11 Twig templates, preprocess hooks, libraries, and theme rendering.
- Status: active
- Bias: theme-first template implementation with minimal preprocess complexity.
- Excluded: diagnosis-only render path investigations (covered by `render-path-debugger`).

## Retrieval Model

- Use `drupal-render` MCP tools (`inspect_theme_state`, `inspect_render_array`) when available to inspect active theme state and suggestions.
- Use `drupal-static` MCP tools to locate existing template preprocess implementations and suggestion alters.

## Legacy-Pattern Traps

- Never hardcode HTML markup directly in preprocess functions when a template override can be used.
- Avoid calling database or entity queries directly inside Twig files; prepare necessary data in preprocess functions.
- Do not bypass Drupal security filters: use `|t` for translatable text and preserve attribute object handling (`{{ attributes }}`).

## Workflow

### 1. Identify Target Template & Context

1. Review handoff details from `render-path-debugger` or issue specification.
2. Determine exact template file name, suggestion hierarchy, and theme or module location.

### 2. Implement Template and Preprocess Logic

1. Create or modify `*.html.twig` template preserving Drupal attribute objects (`attributes`, `title_attributes`, `content_attributes`).
2. Add necessary `hook_preprocess_HOOK()` logic in `.theme` or `.module` files to supply structured template variables.
3. Register required CSS/JS assets in `*.libraries.yml` and attach via `{{ attach_library('theme/library_name') }}` or preprocess `#attached`.

### 3. Verify Template Output

1. Rebuild caches through the project's standard command path (Lando-prefixed, e.g. `lando drush cr`). No MCP server in this project performs cache rebuilds: the `drupal-*` servers are read-only by design.
2. Verify template suggestions and rendered HTML output against requirements.

## Validation Checklist

- [ ] Twig template file matches Drupal naming conventions and suggestion patterns.
- [ ] Attributes object (`{{ attributes }}`) is correctly rendered on container elements.
- [ ] No raw database or entity queries inside Twig templates.
- [ ] Asset libraries declared in `*.libraries.yml` and attached cleanly.

## References

- [Drupal Twig Documentation](https://www.drupal.org/docs/develop/theming-drupal/twig-in-drupal)
