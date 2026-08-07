---
name: ticket-handoff
description: Read validation artifacts and draft concise Jira issue updates containing requirement verdicts, validation run IDs, blocker details, artifact/PR links, and residual human decisions. Use when drafting Jira or issue tracker updates, creating ticket handoff summaries, or posting validation results to tickets.
---


# Ticket Handoff (ticket-handoff)

Draft clear, evidence-backed issue tracker updates from completed validation runs and code artifacts.

## Guardrails

- External writes (Jira comments, status transitions, assignee changes, issue linking) are external mutations and require explicit user review and approval.
- Draft updates using exact requirement IDs (`<TICKET-ID>-AC-XX`) and current revisions from the requirement ledger or validation run artifact.
- Do not fabricate pass verdicts. If any requirement is `BLOCKED`, `DEGRADED`, or `FAIL`, surface it prominently in the update summary.
- Include explicit links to validation reports, test run artifacts, and pull requests.
- Strict standard ASCII punctuation only.

## Workflow

### 1. Ingest Validation & Ledger Artifacts

1. Load `qa/runs/<validation-run-id>/validation.json` and `code-validation-report.md`.
2. Check for `specs/<TICKET-ID>.requirements.yml`. If present, load it to verify current requirement revisions and sources. If absent, record requirement ledger status as `BLOCKED` due to missing artifact `specs/<TICKET-ID>.requirements.yml` from requirement authoring.

### 2. Format Jira Update Payload

Draft a structured Jira update containing:
- **Header**: Ticket ID, Validation Run ID (`validation_run_id`), Aggregate Verdict (`PASS`, `BLOCKED`, or `FAIL`).
- **Requirement Verdicts Table**: Requirement ID, Revision, Actor, Verification Level, Verdict, Summary / Gaps.
- **Blockers & Gaps**: Explicit details for any `BLOCKED` or `FAIL` requirements, missing runtime rungs, or unconfigured test actors.
- **Artifact & PR Links**: Links to generated validation reports, test run logs (`test_run_id`), baseline screenshots, and VCS pull requests.
- **Residual Human Decisions**: Design, security, or visual review items requiring human sign-off.

### 3. Review & Present Draft

1. Display the drafted Jira comment and proposed issue transition in the chat response.
2. Request explicit user confirmation before executing any API call or external issue tracker update.

## Report Format

Return Markdown output presenting the exact drafted Jira comment text and proposed transition state:

```text
Summary: [TICKET-ID] Validation Summary - Aggregate Verdict: PASS / BLOCKED / FAIL

Validation Run ID: <validation_run_id>
PR Link: <pull-request-url>
Report Link: <validation-report-path>

Requirement Verdicts (Rev <N>):
| ID | Actor | Method | Verdict | Notes |
|---|---|---|---|---|
| PSP-123-AC-01 | Editor | Functional Test | PASS | Verified in test_run_id_456 |
| PSP-123-AC-02 | Anonymous | Visual Diff | BLOCKED | Browser driver offline |

Blockers & Action Items:
- PSP-123-AC-02: Requires visual review on local browser environment.

Residual Human Decisions:
- Confirm tab display styling on mobile breakpoint.
```
