---
name: render-path-debugger
description: Diagnose why a Drupal route renders the wrong template, wrong markup, missing libraries, invisible elements, or no markup. Use for theme suggestion failures, preprocess order issues, block placement problems, Twig debug mismatches, and read-only render-path diagnosis before handing a fix to a human or drupal-twig.
---

# Drupal Render Path Debugger

Answer "why is this rendering the wrong template / the wrong markup / no markup at
all?" Diagnose only. Do not implement the fix in this skill.

Load [`../_shared/mcp-lane-preflight.md`](../_shared/mcp-lane-preflight.md). This skill
needs rung 3 for `drupal-render` and rung 4 for delivered output. Discover browser
observation by capability; do not assume a server name. Always run probe 3 when the
complaint is user-visible.

## Guardrails

- Remain report-only. Do not edit templates, preprocess, libraries, block placements, or
  theme settings. Hand fixes to a human or `drupal-twig`.
- Split evidence by question:
  - **HTTP status** -> Bash `curl` (probe 3), independent of browser observation.
  - **Delivered source / Twig debug comments** -> the raw HTTP response body.
  - **Rendered DOM, computed layout, screenshots** -> a connected browser-observation
    server exposing the required capabilities.
- Keep curl and browser request context aligned: URL, host, query, language, cookies and
  authentication. If that cannot be done, compare them as different observations, not as
  a Drupal render divergence.
- Twig debug comments are part of delivered HTML. A bounded browser snapshot may omit
  comment nodes; do not claim that browsers strip them from the DOM.
- Always `close_page_session` for every session you open, including on early exit.
- Do not trust an echoed requested URL as the landing URL. Confirm navigation from
  observed page evidence and the independent HTTP probe; silent redirects are possible.
- Branch browser failures on `isError`, not on the drupal-* `ok` envelope.
- Call `index_status` before local-memory-search. State keyword-only mode when embeddings
  are incomplete.
- Cross-check runtime preprocess chains against `drupal-static` `find_preprocess_functions`
  to catch functions defined but not firing. Filter static finder noise yourself.
- Verify theme/API details against current docs and the project's Drupal 10/11 target when
  a finding depends on version-sensitive theme behavior. Do not hardcode volatile theme
  engine facts.

## Workflow

### 1. Fix the symptom and lane

1. Record the exact route or URL, theme, expected vs observed markup/template, and whether
   Twig debug is expected to be on.
2. Run preflight probes 1, 2, and 3.
3. If curl is 502/503/timeout: that is the finding (appserver/proxy). Stop the render
   chain until serving is restored.
4. If curl is 500: note application failure; continue only as far as logs/render tools
   still help.
5. At rung < 3, mark render-registry steps unavailable.

### 2. Template resolution

At rung 3, using `drupal-render`:

1. When the symptom has a supported node or block target, open with `summarize_render_path`
   on it. One call returns theme hook, resolved template, preprocess count and attached
   libraries - it names the hook that steps 2-3 and section 3 need, and its counts show
   which later surface is worth drilling into. Skip it when the symptom is a route with no
   node/block target, and do not read cacheability into its output.
2. `trace_template_resolution` and `inspect_template_suggestions` accept a theme hook,
   not the full HTTP request context. Use them as registry-level baseline evidence, not
   proof of the route-specific winner or generated suggestion set.
3. If Twig debug is on, read the raw response comments for the actual request. `THEME
   HOOK`, `FILE NAME SUGGESTIONS`, and `BEGIN OUTPUT` identify the delivered hook,
   suggestions, and selected file. Explain differences from the registry baseline without
   assuming either tool modeled the request.

### 3. Preprocess chain

1. `find_preprocess_chain` for the theme hook - execution order.
2. `drupal-static` `find_preprocess_functions` for definitions that should touch the hook
   but may not be firing.
3. Record gaps (defined but absent from runtime chain) as hypotheses, not as automatic
   root causes.

### 4. Render structure, libraries, placement

Use only the tools that match the symptom:

1. `inspect_render_array` for the array structure - node/block targets only, so mark this
   surface unavailable when the route has no supported target ID. Do not re-run
   `summarize_render_path` if section 2 already did. Neither tool supports a cacheability
   conclusion.
2. `inspect_library_attachments` - also node/block only, when markup is present but CSS/JS
   is missing.
3. `inspect_blocks_and_regions` - wrong or empty region / block placement.
4. `inspect_theme_state` / `inspect_themes` when the active theme or negotiation is in
   doubt.

### 5. Delivered output

1. **Status**: already from probe 3.
2. **Source markup**: curl the response body when the question is what Drupal emitted.
3. **Rendered result** (rung 4), when pixels/DOM/layout matter, discover and use tools
   providing these capabilities:
   - open a page session
   - capture a bounded structural snapshot
   - inspect DOM for the suspect selector
   - inspect computed layout when markup exists but nothing is visible
   - capture a region screenshot when useful
   - close every opened session, including on early exit
4. Confirm the observed page and request context from page evidence and the independent
   HTTP probe, not from an echoed requested URL alone.

### 6. Repo search

After naming the theme hook / template stem:

1. `local-memory-search` `search_hybrid` or keyword search for templates, preprocess, and
   suggestion alters mentioning it (custom and contrib paths as needed).
2. Prefer exact names over vague semantic matches when the index is only partially
   embedded.

### 7. Name the divergence

Build the ordered chain and mark the first break:

`route -> theme hook -> suggestions -> winning template -> preprocess order -> render
structure / libraries / placement -> delivered markup`

## Report

Return Markdown in the response unless the user names a path. Do not modify theme code.

Include:

- symptom, URL/route, theme, rung/lane
- curl status class and whether Twig debug comments were available
- ordered chain with the divergence point named
- preprocess defined-but-not-firing gaps, if any
- browser evidence summary (selectors, layout facts, screenshot paths if captured)
- session close confirmation
- handoff: human or `drupal-twig` for the fix; this skill stops at diagnosis

Never claim the template is correct solely because a browser session opened, and never
claim the site is down solely because a Drush render tool failed.
