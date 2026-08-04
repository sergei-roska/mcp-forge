---
name: config-deploy-gate
description: Gate Drupal config deployment drift before import by classifying active-vs-sync differences, dependents, split/recipe state, and residual validation gaps. Use for pre-deploy config review, unexpected drift investigation, and read-only answers to "what will config import change?"
---

# Drupal Config Deploy Gate

Decide whether the config-drift gate passes without importing anything. Do not equate a
clean drift gate with proof that Drupal's config importer will accept the export.

Load [`../_shared/mcp-lane-preflight.md`](../_shared/mcp-lane-preflight.md) first. Prefer
rung 3 (`drupal-config`). At rung 2 switch to the degraded path below and treat coverage
gaps as **block**, not pass.

## Guardrails

- Remain report-only. Do not run `config:import`, `cim`, partial imports, exports, cache
  clears, or config writes.
- Prefer MCP tools over ad-hoc `drush` / filesystem guesses for active-vs-sync facts.
- Treat `ok: true` + `meta.degraded` as inconclusive. For this gate, inconclusive means
  **block**.
- `detect_config_drift` exposes `offset`, so a truncated drift list must actually be paged
  to completion - narrowing with `prefix` / `query` instead leaves objects unreviewed. The
  per-object tools (`diff_active_vs_sync`, `analyze_config_impact`,
  `trace_config_dependencies`, `find_config_owner`) take a single `config_name` and have no
  continuation mechanism; completeness there comes from covering every drifted name.
- Never claim "no unexpected drift" when any required drift step was degraded,
  truncated, failed, or skipped. Never claim "safe to import" from this gate alone.
- At rung 2, explicitly state that split/recipe ownership and `find_config_owner` cannot
  be closed. Do not invent owners.
- Establish installed Drupal major (10 vs 11) and target range only to label the report.
  Do not hardcode version-gated config APIs; verify volatile facts against current docs
  and the live site when they matter.
- Probe 3 (HTTP) is optional here unless the user also asks whether the site currently
  serves. Config gate questions are answered at rung 2 or 3.

## Workflow

### 1. Resolve lane

1. Run preflight probes 1 and 2 from the shared reference.
2. If probe 1 fails, record its error code and continue probe 2. If neither DB nor
   bootstrap state can be established, verdict **block** / runtime state unresolved; do
   not label the whole environment down from the DB probe alone.
3. On rung 2: use the degraded path in section 4. Prefer `drupal-db-ops` for the five
   shared questions; use only the `drupal-config` tools that still answer with
   `meta.degraded` when needed, and surface that partiality.
4. On rung 3: use full `drupal-config`. Record `meta.execution` for every finding family.

### 2. Enumerate drift

1. Call `detect_config_drift` without treating a limited page as the full set. Page with
   `offset` until the enumeration is complete; do not substitute a `prefix` / `query`
   filter for full coverage.
2. If the call returns `ok: false`, stop the gate with **block** and the error code.
3. If `ok: true` with `meta.degraded`, record inconclusive coverage and keep the verdict
   path headed to **block** unless a human later overrides after restoring bootstrap.
4. Build the working list of drifted config object names. Do not classify from the summary
   string alone.

### 3. Diff, impact, ownership (rung 3)

For each drifted object (or a human-scoped subset when the list is huge - state the
subset and that remaining objects are unreviewed):

1. `diff_active_vs_sync` - concrete active vs sync change.
2. `analyze_config_impact` + `trace_config_dependencies` - dependents that import may
   create, update, or orphan.
3. `find_config_owner` - module/theme that provides default or installation config. Treat
   ownership as evidence only; it does not decide whether the intended delivery mechanism
   is sync config, a recipe, or an update hook.
4. `inspect_config_split_state` / `inspect_recipe_state` - mark split-managed or
   recipe-managed objects so they are not treated as ordinary unexpected drift.
5. Compare each object to the current changeset (git diff / ticket scope the user named).
   Classify:
   - **expected** - in the current changeset and matches the intended change
   - **unexpected** - active or sync differs outside that changeset
   - **split-managed** / **recipe-managed** - owned by split or recipe workflow
6. Any **unexpected** object blocks until a human rules on it.

### 4. Degraded path (rung 2)

Prefer `drupal-db-ops` for:

- `detect_config_drift`
- `diff_active_vs_sync`
- `analyze_config_impact`
- `summarize_deployment_risk`
- `inspect_config_object`

Four `drupal-config` tools also survive rung 2 with `ok: true` + `meta.degraded` (sync
storage only): `trace_config_dependencies`, `analyze_config_impact`, `diff_active_vs_sync`,
`inspect_config_object` with `source: both`. Three of those duplicate the `drupal-db-ops`
list above, so reach for the degraded lane for one reason only: **`trace_config_dependencies`
has no `drupal-db-ops` equivalent**, and dependents are otherwise unobtainable at rung 2.
Take the other three from `drupal-db-ops`. Surface the partiality of anything degraded;
never treat it as a clean active-vs-sync read.

Unavailable at rung 2 (fail outright - do not fake):

- `find_config_owner`
- `inspect_config_split_state`
- `inspect_recipe_state`

Report those as open risks. A degraded run **cannot** rule out split-managed config or
name an owner. Default verdict: **block** (inconclusive), even if the visible drift list
looks empty or expected.

### 5. Validation coverage and closing verdict

1. Discover whether the project already has a configured, non-mutating config-import
   validator or dry-run gate. Do not install tooling. If present, run its real project
   command and record its result separately from drift classification. If absent or not
   runnable, report importer validation as an open coverage gap.
2. Call `summarize_deployment_risk` last. Treat it as input, not as a substitute for
   per-object classification or importer validation.
3. Choose exactly one drift-gate verdict:
   - **drift-pass** - rung 3, no degraded/truncated gaps on required drift steps, every
     object classified expected or acknowledged split/recipe, no unexpected drift
   - **block** - any unexpected drift, any required drift step degraded/truncated/failed,
     rung 2 coverage gaps, or human override needed
   - **inconclusive** - evidence incomplete for another reason, such as an undefined
     changeset. Treat deployment as blocked until resolved.
4. State importer validation independently as **passed**, **failed**, or **not checked**.
   `drift-pass` plus `not checked` is not a "safe to import" conclusion.

## Report

Return Markdown in the response, or write to a user-specified path only when asked. Do
not modify config or code.

Include:

- resolved rung and lane (`meta.execution`)
- drift-gate verdict: drift-pass | block | inconclusive
- importer validation: passed | failed | not checked
- whether probe coverage was full or degraded
- table of drifted objects:

| Config name | Class | Diff summary | Dependents / impact | Owner | Split or recipe |
| --- | --- | --- | --- | --- | --- |

- unexpected items that require human ruling
- surfaces that could not be checked (owner, split, recipe, truncated pages, importer validation)
- `summarize_deployment_risk` summary verbatim or closely paraphrased
- recommended next step (restore bootstrap, expand changeset scope, hand to human) - not
  an import command

Never imply that config import was validated by drift analysis or by a run that never
read active storage.
