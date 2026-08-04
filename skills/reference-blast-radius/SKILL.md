---
name: reference-blast-radius
description: Before deleting or changing a Drupal field, bundle, vocabulary, or content type, enumerate config dependents, code and template references, and data-loss surface. Use for destructive content-model changes, field removal or type change prep, and read-only blast-radius review.
---

# Drupal Reference Blast Radius

Before deleting or changing a field, bundle, vocabulary, or content type, enumerate the
evidenced impact and state every coverage gap. Report only; do not perform the change.

Load [`../_shared/mcp-lane-preflight.md`](../_shared/mcp-lane-preflight.md). This skill
needs rung 3 for content and config graphs. Probe 3 is not required unless the user also
asks about a live page.

## Guardrails

- Remain report-only. Do not delete fields, change field types, uninstall modules, run
  updates, or edit config.
- Never report "nothing depends on this" when any required step was truncated, degraded,
  failed, or when code search used an incomplete index without a filesystem fallback.
- Know which of this skill's tools can even be paged. `inspect_field_usage` and
  `inspect_fields` take `offset`, so a truncated result there must be paged to completion;
  both also cut off at `max_chars`, which is a bounded-coverage disclosure rather than
  something `offset` fixes. `inspect_reference_graph`, `inspect_display_modes`,
  `inspect_translation`, `inspect_revisioning` and the `drupal-config` graph tools accept no
  `limit`/`offset` at all - completeness there comes from enumerating every source entity
  type and bundle yourself, not from paging.
- Call `index_status` before local-memory-search. Prefer `search_keyword` on the exact
  machine name; fall back to exact filesystem search over PHP, Twig, and YAML when the
  index is unusable.
- Cardinality and raw storage schema are not reliably available from
  `inspect_fields` verbosity. When data-volume or storage shape matters, read field
  storage from sync config (`drupal-static` `read_sync_config`) or from approved read-only
  SQL via `mysql` after probe 1 succeeds - do not invent cardinality.
- Verify version-sensitive field/storage APIs against current docs and the project's
  target Drupal 10/11 range before recommending a change procedure. This skill answers
  "what is affected?", not "how to migrate".
- When a schema or bulk-data update is required, hand off to `update-hook-safety`. Do not
  author update hooks here.

## Workflow

### 1. Fix the target

1. Record the exact target: field machine name, entity type + bundle, vocabulary, or
   content type, and the intended operation (delete, rename, type change, uninstall).
2. Record installed and target Drupal majors for the report label only.
3. Run preflight probes 1 and 2. On rung < 3, report that content/config graphs are
   unavailable or degraded and stop short of a clean "safe to delete" conclusion.

### 2. Content-model surface

Using `drupal-content` at rung 3:

1. `inspect_field_usage` for every bundle carrying the field (or equivalent for the
   target type).
2. `inspect_reference_graph` is source-scoped, not a reverse lookup. Enumerate relevant
   source entity types and bundles, then filter returned edges by the target entity type
   and allowed target bundles. Do not call it only on the target bundle and assume inbound
   references are complete.
3. `inspect_display_modes` for form/view displays that will be orphaned or emptied.
4. When translation or revisions may apply, `inspect_translation` and
   `inspect_revisioning` - those multiply the data-loss surface.

### 3. Config dependents

Using `drupal-config` on the target's config object name(s):

1. `trace_config_dependencies`
2. `analyze_config_impact`

Surface views, displays, form modes, and other dependent config. Honor `meta.degraded`.
If degraded, mark config blast radius incomplete.

### 4. Code and template references

1. `drupal-static` `trace_runtime_to_code` for runtime objects already identified.
2. Exact keyword search for the machine name across PHP, Twig, and YAML. This catches
   hard-coded usages no dependency graph records, such as `$entity->field_foo`,
   `content.field_foo` in Twig, migration process pipelines, and test fixtures.
3. Separate executable references from comments, examples, and historical update
   artifacts when classifying risk.
4. Do not group `drupal-static` finder hits by the derived `module` field; filter paths
   yourself.

### 5. Data volume at risk

1. From usage and storage evidence, estimate whether data exists for the target (bundles
   with values, reference counts, revision/translation multipliers).
2. If counts are unavailable, say so. Do not claim zero rows without a verified source.
3. Flag destructive operations that need a schema update or data migration for handoff
   to `update-hook-safety`.

### 6. Classify impact

Produce a categorized list. Mark each item's evidence source and completeness:

| Category | Examples | Completeness |
| --- | --- | --- |
| Config dependents | views, displays, form modes, other config | full / truncated / degraded |
| Code references | PHP field access, services, plugins | full / partial index / filesystem only |
| Template references | Twig `content.field_*`, preprocess | full / partial |
| Data volume | rows, revisions, translations, references | measured / unknown |
| Handoffs | update-hook-safety, human product decision | required / not required |

## Report

Return Markdown in the response, or write to a user-specified path when asked. Do not
modify the site.

Include:

- target and intended operation
- rung / lane
- categorized impact tables with evidence sources
- explicit incomplete surfaces (degraded, truncated, index gaps)
- data-loss multipliers (translation, revisioning)
- whether a schema/update-hook handoff is required
- verdict language:
  - **impact enumerated** - required steps complete; list may be non-empty
  - **impact incomplete** - do not proceed; name the gaps
  - never "nothing depends on this" under incomplete coverage

Do not prescribe the field-type-change implementation; point to the project's field-change
procedure or `update-hook-safety` when writing is needed.
