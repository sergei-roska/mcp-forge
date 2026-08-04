# MCP Lane Preflight (shared)

Load this reference before any reporter or auditor step that touches runtime, config,
content, render, ops, or HTTP.

Do not restate this file's lane facts or envelope mechanics inside a skill - a corrected
fact here must not need five edits elsewhere. A skill states only what this file cannot
know: when to run probe 3, which rung blind spots matter for its question, which of *its
own* tools expose a continuation mechanism, and what a partial answer means for its
verdict.

This is a procedure against live MCP servers, not a Drupal documentation rewrite.

## Degradation ladder

| Rung | World state | Servers that answer |
| --- | --- | --- |
| 1 | Nothing running | `drupal-static`, `local-memory-search` |
| 2 | DB reachable, Drupal will not bootstrap | + `drupal-db-ops`; + `drupal-config` tools that return `ok: true` with `meta.degraded` |
| 3 | Drupal bootstraps | + `drupal-ops`, `drupal-config`, `drupal-content`, `drupal-render` |
| 4 | Site serves over HTTP | + Bash `curl` for status; + a connected browser-observation server for what the page shows |

Prefer the Drush lane (`drupal-ops` / full `drupal-config`) when healthy. It is richer.
Switch the whole run to `drupal-db-ops` at rung 2 and declare that in the report.

## Envelope reading (drupal-* servers)

1. `ok: false` -> read `errors[0].code`, not the hint prose.
2. `ok: true` + `meta.degraded` -> real but partial answer. Never collapse into clean success.
3. `counts.truncated: true` -> paginate only when the tool contract exposes `offset`, a
   cursor, or another continuation mechanism. Otherwise narrow time windows and filters,
   then report bounded coverage; never claim a complete count.
4. Do not pass `limit` on a call whose count you will treat as complete. `counts.total` is
   computed after `limit` in some tools and can report the page size as the total with
   `truncated: false`.
5. Record `meta.execution` (`filesystem` / `pdo` / `drush`). Rung-2 runs have no route,
   service, or plugin registry.

Handle by code name: `ENV_NOT_READY`, `DB_CONNECTION_FAILED`, `DRUPAL_BOOTSTRAP_FAILED`,
`WATCHDOG_TABLE_MISSING`, `NOT_FOUND`, `PARSE_ERROR`, `UNEXPECTED_ERROR`.

### Servers outside this envelope

- **Browser observation**: discover the connected server that provides
  `open_page_session`, DOM/layout inspection, screenshots, and `close_page_session`.
  Do not infer its server name. Branch MCP failures on `isError`, not the drupal-* `ok`
  envelope. If its result echoes the requested URL rather than the landing URL, confirm
  navigation using observed page evidence and the independent HTTP probe.
- **`mysql`**: success is a bare JSON array/object; failure is `isError` with a plain
  string. Not part of this preflight. Use only after probe 1 has shown the DB is reachable.

## Probes

Run once per skill invocation. Reuse the resolved rung. If the probes cannot establish
one, report `unresolved` with their error codes.

| # | Probe | Success | Failure |
| --- | --- | --- | --- |
| 1 | `drupal-db-ops` `debug_environment_summary` | DB reachable -> rung >= 2 | Record the error code and keep the DB lane unresolved. Do not infer that the environment is down; continue any independent bootstrap or HTTP probes required by the skill. |
| 2 | `drupal-ops` `debug_environment_summary` | Drupal bootstraps -> rung >= 3 | `DRUPAL_BOOTSTRAP_FAILED` with probe 1 successful -> stay at rung 2 and use `drupal-db-ops`; otherwise bootstrap and DB state remain unresolved. |
| 3 | Bash `curl -sS -k -o /dev/null -w '%{http_code}' --max-time 20 https://<site>/` | 2xx/3xx -> rung 4 | See status reading below |

Probe 3 remains an independent HTTP-status check even when a browser-observation server
is connected. A browser session may follow redirects or open an application error page
without proving the original response status.

### Probe 3 status reading

- **2xx / 3xx** -> the site serves. Do not require 200; a front-page 302 is normal.
- **502 / 503 / connection refused / timeout** -> appserver or proxy is not answering.
  Probe 2 cannot see this.
- **500** -> stack is up; the request failed inside the application.

### When to run which probe

- Skip the whole preflight for pure on-disk scans (rung 1 is always available).
- Run probes 1 and 2 whenever the skill needs DB or bootstrap evidence.
- Run probe 3 whenever the question is user-visible serving ("site down", "500 on /foo",
  render/markup diagnosis). A successful Drush call does not prove the site serves.

## One signal, one question

| Question | Evidence |
| --- | --- |
| Does the site serve? | Bash `curl` status |
| What does the database say? | `drupal-db-ops` (or `mysql` for raw SQL) |
| What does the booted application say? | `drupal-ops` / Drush-lane tools |
| What does the page look like? | Connected browser-observation tools (after the HTTP probe proves serving) |

Do not infer "site down" from a failed DB or Drush call, or "site up" from a successful
one. Finish the independent probes required by the skill. A stopped appserver can be
invisible to the Drush lane when one-off containers still answer.

`drupal-db-ops` `php_version` / host / port describe the MCP host process and forwarded
port. `drupal-ops` describes the container. Different values on a healthy site are not an
incident. At rung 2 you cannot learn the site's PHP version from db-ops.

## local-memory-search

Before any hybrid/semantic/keyword use of this server, call `index_status`. If embeddings
are incomplete, continue with keyword/FTS only and state that coverage limitation. Do not
start or rebuild the index unless the user explicitly approves.
