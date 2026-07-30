# Bug report — failure-path defects in `drupal-ops`, `drupal-db-ops` and `drupal-config`

**Date:** 2026-07-30 (revised same day, see §1; resolved same day, see §1.5)
**Reported from:** `/home/sr/Projects/psp-drupal` (Lando project `busapsp`), while designing agent skills on top of these servers.
**Status:** fixed, except one verification step that needs a deliberately broken site — see §1.5 and §16.

> **Filename retained** from the first revision for continuity with references in
> `psp-drupal/docs/AGENT_SKILLS_AND_RECIPES.md`. The subject is no longer an ops/db-ops
> split — see §1.

---

## 0. Design intent (confirmed by the author, 2026-07-30)

**This is the specification, and the implementation matches it.**

> `drupal-db-ops` works against a **running Drupal** — Lando started. It exists for the
> case of a hard crash, when Drupal is down and `admin/reports/dblog` is unreachable.
> PDO is there to read the database of a dead site.
>
> `drupal-ops` works against a **live Drupal via Drush**.

| Server | Intended lane | Implementation |
|---|---|---|
| `drupal-db-ops` | live DB via PDO; Drupal need not boot | **matches** — `PdoAdapter` only |
| `drupal-ops` | live Drupal via Drush | **matches** — `DrushAdapter` only |
| `drupal-static` | *(filesystem / code — to confirm)* | `FileAdapter` only |
| `drupal-config` | *(not stated)* | `DrushAdapter` only |
| `drupal-content` | *(not stated)* | `DrushAdapter` only |
| `drupal-render` | *(not stated)* | `DrushAdapter` only |
| `drupal-browser` | *(live site over HTTP — to confirm)* | `BrowserAdapter` only |

The intent is enforced in code as an explicit invariant — `drupal-db-ops/src/Adapter/PdoAdapter.php:13-14`:

```
HARD CONSTRAINT: No \Drupal::*, no Drush, no container calls anywhere in
this adapter or the tools that use it.
```

---

## 1. Withdrawn findings from the first revision

The first revision of this report was written on a miscommunicated premise — that
`drupal-ops` was meant to be a **filesystem** lane requiring no running site. That premise
was wrong. It came out of a garbled hand-off between sessions, not from the code. Recorded
here so it does not resurface:

* **Withdrawn — "`drupal-ops` is Drush-backed, not filesystem-backed."** It is Drush-backed
  by design. Not a defect.
* **Withdrawn — "`drupal-db-ops` has zero unique tools."** Factually true (14 tools, all 14
  names also present in `drupal-ops` or `drupal-config`) but **not a defect**. The pairs are
  a deliberate degradation ladder: the Drush version answers when the site is healthy, the
  PDO version answers when it is not. Same question, two failure envelopes.
* **Withdrawn — "the intended split may not be realizable", with Options A and B.** There is
  no architectural question. Nothing to decide.
* **Withdrawn — "no operational lane survives Lando being down."** True but irrelevant:
  `drupal-db-ops` is specified to require Lando up. `drupal-static` covers the offline case.

Also corrected: the pairs are **not near-copies**. Line counts differ substantially
(`DebugCronState` 58 vs 107, `DebugUpdateState` 79 vs 130) because they are independent
implementations through different adapters. The claim of "near-copies that have begun to
diverge" was wrong.

What follows is what survived verification, plus what the verification newly found.

---

## 1.5 Resolution

All findings below are fixed. Every fix carries a regression test, because the reason
these defects survived is that the existing tests could not see them: `drupal-config`'s
smoke suite asserted the buggy `ok:true` behaviour outright, and `drupal-ops`' suite
pattern-matches the generated PHP as a *string* and returns canned rows, so it never
observed which query conditions the snippet applies.

| § | Finding | Resolution |
|---|---|---|
| §2 | `drupal-config` returns `ok:true` when the site is down | Fixed in all 10 tools; `meta.degraded` added where a real partial answer exists |
| §3 | `drupal-ops::debug_state_system` same defect | Fixed; all 14 ops tools now emit `DRUPAL_BOOTSTRAP_FAILED` |
| §4 | dead `request_id` parameter | Removed from the method, the `inputSchema` and the tool description |
| §5 | `severity=0` dropped by `!empty()` | Fixed to `isset()`; audit confirmed it was the only live case of 13 |
| §6 | watchdog text search missed the error text | Both servers now match `message` **and** `variables` |
| §7 | `severity` accepts only exact equality | **Not done** — a feature request, not a defect; deliberately deferred |
| §8 | missing `watchdog` table reported as an opaque error | New `WATCHDOG_TABLE_MISSING` code with an actionable hint |
| §9 | multisite unsupported | Documented in `drupal-db-ops/README.md`; behaviour unchanged |
| §10 | unsafe `strtr()` in `drupal-ops` | Interpolation moved server-side; both servers now share `Envelope::safeTranslate()` |
| §11 | stale `DRUSH_OPTIONS_URI` placeholders | Removed from `mcp-servers-dev.json`; 5 READMEs document the silent-failure risk |
| §12 | `elapsed_ms` always `0` | Real timing in all 7 servers via `shared-args/src/ToolClock.php` |
| §13 | `drupal-content` had no generic catch | `UNEXPECTED_ERROR` added to all 16 tools |
| §14 | `resolveDynamicPort()` uncommitted and untested | Verified against live Lando and covered by 8 unit tests |
| §17 | ambiguous "No Drupal container required" | Replaced in 28 places |
| §1.5 | **Finding 13** (new): a successful Drush call reported as `DRUPAL_BOOTSTRAP_FAILED` | Fixed via `shared-args/src/DrushOutput.php` in all 4 Drush adapters |
| §1.5 | **Finding 14** (new): PHP notice written to the MCP stdout stream | Fixed — output buffer discarded in `finally` only |
| §1.5 | **Finding 15** (new): `inspect_services` killed by an `\Error` from one service | `catch (\Throwable)`; underlying mass-instantiation concern left open |

### Also found while fixing

Three further instances of the same silent-success pattern, not in the original report:

* `drupal-config/src/Tools/DiffActiveVsSync.php` reported `status: 'added'` — *"this
  config object is new"* — when active storage was merely unreadable. It now reports
  `active_unavailable` with `risk_level: unknown`.
* `drupal-db-ops/src/Tools/DebugCronState.php` set `recent_runs = []` when the watchdog
  query failed, reading as *"cron has never logged a run"*. Now `null` plus a reason.
* `drupal-ops/src/Tools/DebugFailedOperations.php` had three empty `catch` blocks inside
  its php-eval snippet, so a cross-domain scan in which every domain errored still
  reported *"0 failures"*. Failed domains are now listed in `unavailable_domains`.

### Verification

Fourteen test suites pass, including 5 new files (73 new assertions):
`shared-args/tests/unit_tool_clock.php`, `shared-args/tests/unit_drush_output.php`,
`drupal-ops/tests/unit_watchdog_query.php`,
`drupal-db-ops/tests/unit_watchdog_sql.php`, `drupal-db-ops/tests/unit_pdo_adapter.php`.
`drupal-config`'s smoke suite grew a failure-path half (11 tests) driven by a new
`MOCK_DRUPAL_DOWN` mode in its mock `lando`.

Live probes against `psp-drupal` (Lando up, Drupal 10.6.13):

* **`resolveDynamicPort()` confirmed working.** `settings.php` names host `database`;
  the adapter rewrote it to `127.0.0.1:32773`, matching `lando info`. Without this the
  server cannot connect at all — so its primary use case did rest on unshipped code.
* **§6 confirmed on real data** (10,271 watchdog rows). Rows matched, before → after:
  `RestException` 0 → 4, `ParseError` 0 → 2, `PhpCommands` 0 → 7, `.module` 0 → 4,
  `thebrandusa` 6 → 905. Every one of those is a term you would actually search for
  while triaging a crash, and every one previously returned nothing.
* **§8 detection confirmed against real MySQL 8.0**: a missing table yields SQLSTATE
  `42S02`, correctly classified; a missing *column* yields `42S22` and is correctly
  **not** classified as a missing table.
* **Healthy path intact**: all 10 `drupal-config` tools return `ok:true` against the
  live site, so the error-path rewrite did not break normal operation.
* **§2 fix confirmed end-to-end through the real adapter** (no mocks): pointed at a
  directory with no Drupal and no Drush, all 10 tools return `ok:false` —
  9 × `DRUPAL_BOOTSTRAP_FAILED`, plus `NOT_FOUND` from `trace_config_dependencies`,
  which is correct because its filesystem fallback found no sync directory. Before the
  fix every one of these returned `ok:true`. This, plus the 11 fixture tests, is the
  verification the §2 fix rests on — see the correction below.
* **`drupal-db-ops` answers with the appserver stopped**: with `busapsp_appserver_1`
  down and the database up, it returned Drupal 10.6.13, maintenance mode, and watchdog
  entries. This is the first real-environment confirmation of the server's purpose.
* **`elapsed_ms` confirmed non-zero**: 910 ms for a first `drupal-db-ops` call
  (the one-off `lando info` shell-out), then 1–6 ms once the connection is cached;
  556–1542 ms for `drupal-config` tools over Drush.

### Finding 13 (HIGH) — a successful Drush call was reported as a bootstrap failure

Found by probing with the appserver container stopped, and the reason the first attempt
at that probe was misread.

With `busapsp_appserver_1` stopped, `lando drush` starts a **one-off** container, runs
the command successfully, removes the container, and writes the removal notice to
**stdout**, after the payload:

```
{"probe":"ok"}
Going to remove busapsp_appserver_1
```

Exit code is 0 and the JSON is intact, but all four Drush adapters ran `json_decode()`
over the whole stream, which fails with "Syntax error". The result was
`DRUPAL_BOOTSTRAP_FAILED` with the hint *"Make sure your local site is running and
bootstrapped"* — for a call that had in fact answered correctly.

This is the mirror image of §2: a **false failure** rather than a false success, and it
lands precisely when a site is being recovered — the worst moment to tell an agent the
site is unreachable, since the obvious next step is to start rebuilding something that
already works.

**Fixed** in `shared-args/src/DrushOutput.php`, used by all four Drush adapters: the
JSON span is extracted from the stream instead of decoding the stream whole. Clean
output passes through untouched; truncated JSON still fails. 10 unit tests in
`shared-args/tests/unit_drush_output.php`, including the verbatim captured stdout.

Verified end-to-end: with the appserver stopped, `inspect_plugins`, `inspect_routes` and
`search_runtime_objects` now return real data (114 plugins, 500 routes) where they
previously returned a spurious `DRUPAL_BOOTSTRAP_FAILED`.

### Correction to an earlier claim in this section

An earlier revision of this section reported that stopping the appserver produced a
genuine degraded state in which 7 `drupal-config` tools failed with
`DRUPAL_BOOTSTRAP_FAILED` and 4 returned `ok:true` with `meta.degraded`. **That reading
was wrong.** Those failures were the Finding 13 artefact, not bootstrap failures; the
four "degraded" results were degraded for the same spurious reason. Re-running the same
probe with Finding 13 fixed, all 11 tools return `ok:true` with real data — because
Drush bootstraps perfectly well inside the one-off container.

The correct conclusion: **stopping the appserver does not represent "Drupal will not
bootstrap" under Lando.** Lando transparently runs the command in a throwaway
container, so Drush-backed tools keep working. Two earlier attempts to fake the state
also failed and prove nothing: pointing Drush at a Drupal-less directory via `--root`
(Drush ignored the option), and reading a run whose later tools succeeded only because
`lando drush` had restarted the container mid-probe.

### The degraded-state probe, finally performed

Authorised afterwards, so the gap noted above is now closed. The state was produced by
appending a runtime `throw` to the **end** of `web/sites/default/settings.php` — after
the includes that populate `$databases`. That is the exact shape the design cares about:
credentials readable, Drupal unable to boot. The file was backed up first, restored
immediately after, and verified byte-identical afterwards by both md5 and `git diff`
(it is tracked). A syntax error was deliberately *not* used, because it would have left
`$databases` unpopulated and broken both lanes instead of separating them.

| Lane | Result with Drupal unable to bootstrap |
|---|---|
| `drupal-db-ops` (PDO) | **All tools work.** Returned Drupal 10.6.13, maintenance mode, and watchdog entries |
| `drupal-ops` (Drush) | **14/14 fail** with `DRUPAL_BOOTSTRAP_FAILED`, including `debug_state_system` (§3) |
| `drupal-config` (Drush) | **7 fail** with `DRUPAL_BOOTSTRAP_FAILED`; **4 return `ok:true` with `meta.degraded`** — precisely those with a real sync-storage answer: `inspect_config_object` (source `both`), `diff_active_vs_sync`, `trace_config_dependencies`, `analyze_config_impact` |

This is the specification behaving as written, and it confirms the §2 and §3 fixes in the
one state that matters. Note that `inspect_config_object` with `source: active` fails
while `source: both` degrades — the distinction the fix introduced.

Two further defects surfaced only in this state; both are described below.

### Finding 14 (HIGH) — a PHP notice was written to the MCP protocol stream

With a `settings.php` that throws, `drupal-db-ops` emitted:

```
PHP Notice:  ob_end_clean(): Failed to delete buffer. No buffer to delete in
.../drupal-db-ops/src/Adapter/PdoAdapter.php on line 152
```

`readCredentials()` called `ob_end_clean()` inside the `catch` **and** again after the
`try`/`catch`, so the second call had no buffer left. On the PHP CLI, notices go to
stdout — the same stream the MCP stdio transport uses for JSON-RPC. Non-protocol bytes
there can corrupt the session, and it fired only on a `settings.php` that throws, which
is this server's entire reason to exist.

**Fixed**: the buffer is now discarded in a `finally` block and nowhere else. Re-probed
with the break in place — output clean, credentials still resolved, tools still answer.

### Finding 15 (MEDIUM) — `inspect_services` instantiates every service and swallowed only `\Exception`

`drupal-ops/src/Tools/InspectServices.php:47` called `$container->get($id)` for **every**
service just to read its class name — 1,020 of them on this site — inside
`catch (\Exception $e)`. Instantiating a service can raise an `\Error` (missing class,
bad type, failed dependency), which `\Exception` does not catch; uncaught inside
`drush php-eval`, that terminates the whole process, so one unhealthy service among
hundreds makes the tool fail outright instead of reporting the other 1,019.

Observed once as `Drush execution failed (exit code 1): [warning] Drush command
terminated abnormally.` on the **healthy** site, immediately after the settings.php
restore. **Changed to `catch (\Throwable`**, recording `uninstantiable: <reason>` as the
class instead of dying.

Honesty about causation: the failure has not reproduced — three subsequent runs pass and
report zero uninstantiable services, so the `\Throwable` fix was not exercised in them
and is **not proven** to be what cleared the original failure. It is correct on its own
merits. The underlying design concern is separate and unaddressed: instantiating 1,020
services to read their class names is expensive and has side effects (connections,
sessions), and no limit or offset reduces it because the loop runs before the slice.

### Skill-design consequences

* **A stopped appserver is invisible to the Drush lane.** `lando drush` silently starts a
  one-off container, so Drush tools keep working with the appserver down. A skill cannot
  infer "the site is down" from a Drush tool failing, nor "the site is up" from one
  succeeding. Use `drupal-browser` for "does it serve" and `drupal-db-ops` for "what does
  the database say".
* **Branch on `meta.degraded`, not on `ok` alone.** In the degraded state 4 of 11
  `drupal-config` tools legitimately return `ok:true`; only `meta.degraded` distinguishes
  those partial answers from complete ones.

### Performance note

The first `drupal-db-ops` call in a server's lifetime costs roughly 900 ms because
`resolveDynamicPort()` shells out to `lando info --format json`. The PDO connection is
then cached for the life of the process, so later calls are single-digit milliseconds.
Acceptable, but now visible in `elapsed_ms` and worth knowing before it is mistaken
for a slow query.

---

## 2. Finding 1 (HIGH) — `drupal-config` reports `ok: true` when the site is down

**All 10 tools** in `drupal-config` catch `\Exception` — which includes Drush bootstrap
failure — and return a **success** envelope. `errors[]` stays empty. There is no
`DRUPAL_BOOTSTRAP_FAILED` anywhere in `drupal-config/src/Tools/`; the only codes it can emit
are `PARSE_ERROR` and `NOT_FOUND`, neither reachable from an infrastructure failure.

Three variants, in descending order of danger:

**a. Empty data, no marker at all.** An agent sees a legitimate-looking empty result.

| File | Line | Returned on bootstrap failure |
|---|---|---|
| `InspectConfigSplitState.php` | 51 | `ok:true`, `data: []` — reads as "0 config splits" |
| `InspectRecipeState.php` | 42 | `ok:true`, `data: []` — reads as "0 recipes" |
| `DebugStateSystem.php` | 106 | `ok:true`, `data: []` — reads as "no state keys" |

The error text is appended to `summary` ("State System: offline. Error: …"), so it is
recoverable only by an agent that parses prose. `ok`, `data` and `errors` all say success.

**b. Null/empty result with a warning buried inside `data`.**

| File | Line | Returned on bootstrap failure |
|---|---|---|
| `DetectConfigDrift.php` | 126 | `ok:true`, `drift_count: null`, `warning` inside `data[0]` |
| `DiffActiveVsSync.php` | 115 | `ok:true`, `status: active_unavailable`, `warning` inside `data[0]` |
| `FindConfigOwner.php` | 52 | `ok:true`, fallback object |
| `AnalyzeConfigImpact.php` | 72 | `ok:true`, `error` key inside `data[0]` |
| `SummarizeDeploymentRisk.php` | 82 | `ok:true`, `blockers: [<exception text>]` |
| `InspectConfigObject.php` | 55 | `ok:true`, `warning` inside data |

**c. Genuine filesystem fallback** — `TraceConfigDependencies.php:117` sets
`method: filesystem_fallback` and does real filesystem work. Defensible; keep, but it should
still mark degradation in `meta`, not only in `data`.

**Why this is the top finding.** `detect_config_drift` and `summarize_deployment_risk` are
exactly the tools a config-deploy gate calls. With Drupal down, `detect_config_drift` returns
`ok: true` and `drift_count: null`; an agent checking `ok` and then `drift_count > 0` reads a
**green light**. The failure mode is a deploy proceeding on the belief that drift was
checked and found clean.

**Fix.** Catch `AdapterException` separately from `\Exception` and emit
`Envelope::error('DRUPAL_BOOTSTRAP_FAILED', …)`, as `drupal-ops`, `drupal-content` and
`drupal-render` already do. Where a partial answer is genuinely available (variant c), keep
`ok: true` but set a `degraded: true` flag in `meta` so the condition is machine-readable.

---

## 3. Finding 2 (HIGH) — `drupal-ops::debug_state_system` has the same defect

`drupal-ops/src/Tools/DebugStateSystem.php:107` returns `ok:true` with `data: []` on any
exception — identical to §2a. It is the **only** one of `drupal-ops`' 14 tools that never
emits `DRUPAL_BOOTSTRAP_FAILED`; the other 13 handle it correctly.

Both this file and its `drupal-config` twin carry the docblock note "mirrored for
availability in ops context; canonical SQL impl lives in `drupal-db-ops`". The mirroring
propagated the defect to all three copies — only the `drupal-db-ops` original
(`DB_CONNECTION_FAILED`, 14/14 tools) is correct.

---

## 4. Finding 3 (MEDIUM) — `request_id` in `drupal-ops::debug_watchdog` is a dead parameter

`drupal-ops/src/Tools/DebugWatchdog.php:31-32` declares the parameter and line 49 passes it
into `$params['request_id']`. The `php-eval` snippet (lines 53–76) **never reads it** — no
`->condition('request_id', …)` exists.

An agent filtering by request ID receives **unfiltered** results and treats them as
filtered — the intended use ("show everything from the request that crashed") returns the
last 50 entries from all requests instead.

This inverts the first revision's framing. The problem is not that `drupal-db-ops` lacks the
filter; it is that `drupal-ops` advertises one that does nothing.

**Fix.** Either wire the condition up, or drop the parameter. Note that core's `watchdog`
schema has no `request_id` column in all supported versions — confirm the column exists in
this project's schema before implementing, otherwise dropping the parameter is the correct
resolution.

---

## 5. Finding 4 (MEDIUM) — `severity=0` (Emergency) is silently ignored in `drupal-ops`

`drupal-ops/src/Tools/DebugWatchdog.php:57`:

```php
if (!empty($params['severity'])) $query->condition('severity', $params['severity']);
```

`empty("0")` is `true`, so severity `0` — **Emergency**, the most severe level and the one
that matters most in a crash — never becomes a condition. The call returns unfiltered
entries with no indication the filter was dropped.

`drupal-db-ops` is correct here: `if ($severity !== null)`
(`drupal-db-ops/src/Tools/DebugWatchdog.php:54`).

Scope check: the `!empty($params[...])` pattern occurs 13 times, all inside `drupal-ops`
(zero in `drupal-config`, `drupal-content`, `drupal-render`). The other 12 uses are
`include_*` booleans or string filters where falsy-`"0"` is not a meaningful value, so
`severity` is the only live instance.

**Fix.** `isset()` or `!== null` instead of `!empty()`.

---

## 6. Finding 5 (MEDIUM) — watchdog text search misses the actual error text

Both implementations filter on the `message` column:

* `drupal-ops/src/Tools/DebugWatchdog.php:59` — `condition('message', '%…%', 'LIKE')`
* `drupal-db-ops/src/Tools/DebugWatchdog.php:63` — `AND message LIKE :query`

`message` holds the **untranslated template**, e.g.
`%type: @message in %function (line %line of %file).` The class name, file path and
exception text live in the serialized `variables` column. Both tools unserialize and
interpolate `variables` *after* the query, for display only.

So searching for a crashed module's class name, or for a path, will usually match nothing —
while the entries are present in the result set of an unfiltered call. False negative in
precisely the triage case `drupal-db-ops` exists for.

**Fix.** Also match `variables` (`OR variables LIKE :query`), or filter post-interpolation
in PHP and adjust `counts`. Whichever is chosen, document that `query` matches the template
and not the rendered message.

---

## 7. Finding 6 (LOW) — `severity` accepts only exact equality

Both versions compare with `=`. "Everything from Emergency through Error" — the normal
opening move in incident triage — requires four separate calls instead of `severity <= 3`.
Worth supporting a comparison operator or a list.

---

## 8. Finding 7 (LOW, expectation-setting) — the fatal that killed the site is usually not in `watchdog`

Not a code defect, but it must be stated before skills are written on top of this.

A PHP fatal or WSOD occurring before or during bootstrap never reaches dblog — it lands in
the PHP error log. `drupal-db-ops` can therefore answer *"what was happening before the
site died"*, not *"what killed it"*. Skill procedures must not promise the latter.

Related, and fixable: if `dblog` is uninstalled or logging is routed to syslog/monolog, the
`watchdog` table does not exist. PDO raises an exception, which is caught as
`UNEXPECTED_ERROR` with the hint *"Check server logs for details"*
(`drupal-db-ops/src/Tools/DebugWatchdog.php:115-118`) — useless in this situation. It should
detect the missing table and say that `dblog` may not be installed.

---

## 9. Finding 8 (LOW) — `drupal-db-ops` does not support multisite

`drupal-db-ops/src/Adapter/PdoAdapter.php:130` hardcodes
`$this->drupalRoot . '/sites/default/settings.php'`. For any site directory other than
`default`, credentials are not found and every tool fails with
`settings.php not found at: …`. Fine for now; document the limitation.

---

## 10. Finding 9 (LOW) — `drupal-ops` interpolates watchdog variables unsafely

`drupal-ops/src/Tools/DebugWatchdog.php:71`:

```php
if (is_array($vars)) $message = strip_tags(strtr($message, $vars));
```

Bare `strtr()` on values that may be objects or arrays. `drupal-db-ops` routes the same data
through `Envelope::safeTranslate()`
(`drupal-db-ops/src/Support/Envelope.php:52`), which coerces scalars, nulls and objects, and
specifically handles `\__PHP_Incomplete_Class` — a serialized object whose class no longer
exists, i.e. exactly what a removed or broken module leaves behind.

The more robust implementation is in the server that runs when things are already broken,
which is the right way round, but `drupal-ops` should reuse `safeTranslate()` rather than
risk a TypeError while reading logs.

---

## 11. Finding 10 (MEDIUM) — stale `DRUSH_OPTIONS_URI` placeholders, and the variable *is* honoured

Carried over from the first revision and now confirmed. The first revision speculated the
variable "appears to be unused or overridden" — **that was wrong.** It is read and applied:
`drupal-ops/src/Adapter/DrushAdapter.php:99`

```php
$drushUri = getenv('DRUSH_OPTIONS_URI') ?: getenv('DRUSH_URI');
if ($drushUri) { $drushCommand[] = '--uri=' . $drushUri; }
```

Identical code in `drupal-config:94`, `drupal-content:96`, `drupal-render:99`.

Drush still reached the container because `--uri` governs URL generation and multisite
resolution, not bootstrap. On a single-site install a wrong value fails **silently** — which
is the worse outcome, not a harmless one. Anything producing absolute URLs, or
`drupal-render` output sensitive to `--uri`, can be quietly wrong.

Four tracked placeholders reference **DDEV** while this project runs on **Lando**:

| File | Line | Server | Value |
|---|---|---|---|
| `mcp-servers-dev.json` | 21 | `drupal-config` | `http://your-drupal-site.ddev.site` |
| `mcp-servers-dev.json` | 32 | `drupal-content` | `http://your-drupal-site.ddev.site` |
| `mcp-servers-dev.json` | 43 | `drupal-ops` | `http://your-drupal-site.ddev.site` |
| `mcp-servers-dev.json` | 54 | `drupal-render` | `http://your-site.ddev.site` |

The same four values are present in `~/.claude.json` on this machine.

**Fix.** Remove the key from the template rather than shipping a plausible-looking wrong
value — an absent `--uri` lets Drush use its own default, which is correct more often than a
placeholder pointing at the wrong local dev stack.

---

## 12. Finding 11 (LOW) — `elapsed_ms` is always `0`, in every server, on every path

Broader than the first revision stated. Not "not recorded on the error path": hardcoded `0`
in `Envelope.php` of **all 7 servers**, in **both** `ok()` and `error()` (e.g.
`drupal-ops/src/Support/Envelope.php:20` and `:40`). `grep microtime` across `*/src` and
`*/bin` matches only `drupal-browser/src/Adapter/BrowserAdapter.php:72-75`, where it drives
a timeout loop.

No tool call in this project has ever been timed. Either thread real timing through
`Envelope` or drop the field, but it should not report a measurement it never takes.

---

## 13. Finding 12 (LOW) — `drupal-content` has no handler for unexpected exceptions

`drupal-content/src/Tools/` emits `DRUPAL_BOOTSTRAP_FAILED` 16 times and `UNEXPECTED_ERROR`
zero times — the only Drush-backed server with no generic catch. Non-adapter exceptions
propagate raw to the MCP layer instead of returning a structured envelope. Inconsistent with
`drupal-ops` (13/13) and `drupal-render` (10/10).

---

## 14. Uncommitted work relevant to the crash scenario

`git diff drupal-db-ops/src/Adapter/PdoAdapter.php` shows `detectEnvironment()` and
`resolveDynamicPort()` present only in the working copy. They resolve the host-side
forwarded DB port via `lando info --format json` / `ddev describe -j`, rewriting the
in-container host `database` to `127.0.0.1:<forwarded port>`.

Without this, PDO from the host cannot connect at all — so the primary use case of
`drupal-db-ops` depends on unshipped code. Should be committed and covered by a smoke test.

---

## 15. Capability matrix (all 7 servers)

The artefact the skill design needs. Derived from source, one adapter per server.

| Server | Adapter | `meta.execution` | Requires | Code when unavailable |
|---|---|---|---|---|
| `drupal-static` | `FileAdapter` | filesystem | project root resolvable; **nothing running** | `ENV_NOT_READY` (12/12) |
| `drupal-db-ops` | `PdoAdapter` | `pdo` | DB service reachable; Drupal need **not** boot | `DB_CONNECTION_FAILED` (14/14) |
| `drupal-ops` | `DrushAdapter` | `drush` | appserver + DB + successful bootstrap | `DRUPAL_BOOTSTRAP_FAILED` (14/14 — was 13/14, §3) |
| `drupal-content` | `DrushAdapter` | `drush` | appserver + DB + successful bootstrap | `DRUPAL_BOOTSTRAP_FAILED` (16/16), `UNEXPECTED_ERROR` (16/16 — added, §13) |
| `drupal-render` | `DrushAdapter` | `drush` | appserver + DB + successful bootstrap | `DRUPAL_BOOTSTRAP_FAILED` (10/10) |
| `drupal-config` | `DrushAdapter` | `drush` | appserver + DB + successful bootstrap | `DRUPAL_BOOTSTRAP_FAILED` (fixed — was **none**, §2) |
| `drupal-browser` | `BrowserAdapter` | browser/HTTP | site reachable over HTTP | `ENV_NOT_READY`, `NOT_FOUND`, `UNEXPECTED_ERROR` |

**Degradation ladder for skill authors:**

1. Nothing running → `drupal-static` only.
2. Lando up, Drupal will not boot → add `drupal-db-ops`.
3. Drupal boots → add `drupal-ops`, `drupal-config`, `drupal-content`, `drupal-render`.
4. Site serves HTTP → add `drupal-browser`.

Two caveats established by the probes in §1.5:

* **A stopped appserver is invisible to the Drush lane.** `lando drush` starts a one-off
  container, so rung 3 keeps answering with the appserver down. A skill must not infer
  site availability from a Drush tool succeeding or failing — use `drupal-browser` for
  "does the site actually serve", and `drupal-db-ops` for "what does the database say".
* **`meta.degraded` is the signal to branch on, not `ok`.** A `degraded` answer is real
  but partial — typically sync storage on disk with active storage unreadable. Skills
  should surface that rather than treating it as a clean result.

Since §2 is fixed, `drupal-config` is now safe to branch on: at rungs 1–2 it fails with
`DRUPAL_BOOTSTRAP_FAILED`, and where sync storage on disk still yields a real partial
answer it returns `ok: true` with `meta.degraded` set. Skills should treat
`meta.degraded` as "this answer is incomplete, say so" rather than as success.

---

## 16. Checklist

1. ~~**§2** — `drupal-config`: emit `DRUPAL_BOOTSTRAP_FAILED` instead of `ok:true` in all 10 tools; add `meta.degraded` where a real partial answer exists.~~ **Done.**
2. ~~**§3** — same fix in `drupal-ops::debug_state_system`; re-check both mirrored twins afterwards.~~ **Done** — the `drupal-db-ops` original was already correct.
3. ~~**§4** — `request_id`: wire up or remove.~~ **Removed** — core's `watchdog` has no such column in Drupal 10.6.
4. ~~**§5** — `!empty()` → `isset()` for `severity`.~~ **Done.**
5. ~~**§6** — make watchdog `query` search `variables` too, or document the limitation.~~ **Done**, both servers.
6. ~~**§11** — remove the four `DRUSH_OPTIONS_URI` placeholders from `mcp-servers-dev.json` and `~/.claude.json`.~~ **Done in both.** In `~/.claude.json` the four `env` blocks collapsed to `{}`; verified surgical by structural comparison against a backup, permissions (`0600`) preserved.
7. ~~**§14** — commit `resolveDynamicPort()` with a smoke test.~~ **Tested and verified against live Lando**; still uncommitted — the working tree holds the fix.
8. ~~**§12** — real `elapsed_ms`, or remove the field.~~ **Done** for all 7 servers.
9. ~~**§7, §8, §9, §13** — lower priority; batch together.~~ **§8, §9, §13 done. §7 deliberately not done** — a `severity` range operator is a feature, not a defect.
10. ~~Re-probe with Lando **up but Drupal broken**.~~ **Done** — see "The degraded-state probe, finally performed" in §1.5. `drupal-db-ops` answers fully; `drupal-ops` fails 14/14; `drupal-config` fails 7 and degrades 4. The probe itself surfaced Findings 14 and 15.

### Left open deliberately

* **§7** — a `severity` range operator (`<= 3`) instead of exact equality. A feature, not a defect.
* **Finding 15's design half** — `inspect_services` instantiates all ~1,020 services to read their class names, with side effects, before any limit is applied. The crash is contained; the cost is not addressed.
* **Nothing is committed.** All work is in the working tree.

---

## 17. Process lesson

The tool descriptions say **"No Drupal container required"** — 15 occurrences in
`drupal-db-ops/bin/server.php` plus tool docblocks. *Container* there means Drupal's
dependency-injection container. The reader took it to mean the Docker container and drew the
opposite conclusion about what `drupal-db-ops` needs, which is how the first revision of this
report came to be written against a wrong premise.

The phrasing is technically accurate and load-bearing — it is the sentence that distinguishes
this server from `drupal-ops`. It should be made unambiguous rather than deleted:

> Requires: database reachable. Does not require Drupal to bootstrap.
