---
name: dev-shipcode
description: Validate branch policies, commit conventions, PR descriptions, and CI workflow status against project rules (e.g. AGENTS.dist.md) before pushing code or merging pull requests. Use when preparing to push code, creating pull requests, validating CI workflow status, or checking branch shipping policies.
---


# Delivery Integration & Shipping (dev-shipcode)

Enforce project branch, commit, PR, and CI policies before delivery to remote repositories.

## Guardrails

- External VCS operations (git push, PR creation, PR merge, CI workflow rerun) are external actions requiring explicit user approval.
- Local `PASS` verdicts do NOT override failing or missing mandatory CI runs. CI is an independent mandatory evidence source.
- Validate project policy from `AGENTS.dist.md` or repository guidelines before proposing branch creation, commits, or PR target branches.
- Require verified requirement traceability and validation run artifacts (`qa/runs/<validation-run-id>/validation.json`) prior to shipping. If validation artifacts or `specs/<TICKET-ID>.requirements.yml` are absent, set shipping status to `BLOCKED`, naming the missing artifact and expected producer.
- Strict standard ASCII punctuation only.

## Workflow

### 1. Ingest Project Policy & Local Validation

1. Read repository policy file (`AGENTS.dist.md`, `README.md`, or `.github/PULL_REQUEST_TEMPLATE.md`).
2. Verify local validation status from `qa/runs/<validation-run-id>/validation.json` and `code-validation-report.md`. If validation artifacts or `specs/<TICKET-ID>.requirements.yml` are absent, return `BLOCKED`, naming the missing artifact and upstream producer step required.
3. Check Git branch name, target base branch, staged/committed changeset, and commit message formatting against project conventions.

### 2. Verify CI Evidence

1. If a PR or remote branch already exists, query CI status (workflow run status, commit SHA, job outcomes).
2. Record CI status (`SUCCESS`, `FAILURE`, `PENDING`, or `NOT_TRIGGERED`), workflow URL, target commit SHA, and failing job names.
3. Treat failing or missing mandatory CI checks as an explicit delivery blocker.

### 3. Draft Shipping & PR Proposal

Construct shipping proposal containing:
- Target base branch and head branch names.
- Git commit message / PR title and structured description body matching PR template.
- Link to local validation run ID (`validation_run_id`) and aggregate verdict.
- CI Workflow Evidence Summary.
- Reminder for project-specific rules (e.g., dual PR requirements, release notes, or config deployment dependencies).

### 4. Review & Execute Explicit Pushes / PRs

1. Display the drafted commit/PR message and CI status in the chat response.
2. Request explicit user confirmation before running `git push`, creating a PR, or triggering merges.

## Report Format

Return Markdown report containing:

- Delivery Status (`READY_TO_SHIP`, `BLOCKED_BY_POLICY`, or `BLOCKED_BY_CI`)
- Project Policy Checklist (Base branch match, commit message format, changeset boundary, dual PR check)
- Local Validation Status (`validation_run_id`, aggregate verdict)
- CI Evidence Summary (Workflow run URL, commit SHA, job status)
- Proposed Git Commands & PR Description Draft
- Required Human Approvals
