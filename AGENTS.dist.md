# Project name

Behavior rules for AI coding agents working in this repository.

**Scope:** this file holds *project-specific rules that change how an agent acts* — nothing else. Project *knowledge* (architecture, module purpose, setup, deployment) belongs next to the code it describes: each module's `README.md` / `*.info.yml` `description:` and the root `README.md`. Do not duplicate that knowledge here; retrieve it on demand instead.

**Layout:** our skills live only in `.agents/skills/`. Vendor/third-party skills (e.g. Speckit) stay under `.claude/skills/`.

## Environment

- Drupal project run via **Lando**. Prefix every dev command with `lando` (drush, phpcs, composer, npm). Running them host-side uses the wrong environment and silently misbehaves.

## Safety

- **Never read `*.sql` / `*.sql.gz`.** DB dumps in this repo contain real partner PII and are large — reading them leaks sensitive data and blows the context window.
- **Never read files outside the project root**, even if they are open in the IDE.

## Working style

- Do only what was asked. If you spot adjacent work that seems worthwhile, propose it first — don't do it silently.
- Strictly avoid book typography: do not use em-dashes (—), en-dashes (–), ellipsis symbols (…), or typographic curly/guillemet quotes (« » „ “). Use only standard keyboard ASCII characters: straight quotes ("), standard hyphens (-), and regular dots (...) for punctuation.
- Set verbosity level to low for all outputs and operations: provide concise, direct answers with minimal explanation, omitting unnecessary details and conversational filler.

## Pull requests

- For every new ticket, create the working branch from `stage` (not from `dev` or `main`).
- Every completed ticket needs **two** pull requests: one targeting `dev` and one targeting `stage`.
- When a ticket is approaching completion (implementation done, about to commit/push/open a PR, or the user signals wrap-up), **remind** them to open both PRs - do not assume a single PR into `dev` is enough.

## Task intake

- Starting any ticket/task (`/start-ticket PSP-123`, "do PSP-123", a Jira ID or task URL): follow [spec-start-ticket.md](spec-start-ticket.md) — fetch the ticket, decompose, map entities by inspection, stop on intent ambiguity. Intake is not execution: no code changes until the plan/spec is approved.
- Model and escalation recommendations come from [spec-model-selection.md](spec-model-selection.md) — read it at the point of recommendation, never recommend models from memory.

## Knowledge retrieval

- **Project Knowledge:** Use `local-memory-search` (or similar connected RAG MCP server) to search and query project-specific documentation, Architecture Decision Records (ADRs), and internal API schemas. Always query this base before assuming architectural patterns or how internal microservices work.

## Drupal config edits

- Before ANY edit to a view (`views.view.*`) or a block/page rendered by a view: load the `drupal-views-safe-edit` skill and follow it fully. Never edit the default display for a single-display task; if the task's scope (one display vs whole view) is ambiguous, ask before editing.
- The same skill applies to other inherited config with multiple consumers (field storage `field.storage.*` vs per-bundle `field.field.*`, shared display/form modes): determine the blast radius before the edit, not after.

## Drupal code scaffolding

- Before creating module / controller / form / service / entity / plugin / test **boilerplate**, run `lando drush generate … --answers='…'` (or `--answer=`) first. Do not hand-write the scaffold.
- Hand-write only what the generator does not cover, or edits on top of the generated files (business logic, project-specific wiring).
- Interactive `drush generate` without answers is forbidden - prompts hang the agent. Always pass `--answers` / `--answer`.
- After generation, verify the expected files exist on disk; then implement business logic by hand.

## Code quality

- **Drupal Coding Standards:** Always validate any written PHP code by running `lando phpcs --standard=Drupal,DrupalPractice <file>` before considering a code-writing task complete. Fix any reported standards violations automatically.
- **Automated Testing:** When creating or refactoring PHP code, run existing tests via `drupal-testing` (or `lando phpunit`) or generate new test skeletons to verify functionality before marking the task complete.

## Tool selection

Connected MCP servers are preferred over built-in shell/CLI when they can do the job. Do not default to `drush`, `mysql`, raw HTTP, or ad-hoc scripts out of habit — check whether an MCP tool covers the operation first.

1. **MCP first** — for Drupal runtime, config, content model, DB queries, Jira/Confluence, and other areas with a connected MCP server, use that MCP tool.
2. **Shell / CLI fallback** — use shell only when no MCP tool covers the operation.
3. **No invented state** — do not guess environment, config, or data that MCP (or another check) can verify.
