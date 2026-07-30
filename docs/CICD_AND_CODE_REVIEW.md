# CI/CD Integration & Automated Code Review Specification

This document details the CI/CD automation pipelines and code review specifications for the **Drupal MCP Forge** ecosystem. It defines automated pipeline gates, visual regression testing, documentation maintenance, and security matrix verification using the Drupal MCP servers.

---

## 1. Core CI/CD Pipelines

### 1.1 Config Drift & Deployment Risk Guard
* **Goal**: Automated CI/CD verification of configuration changes, active vs sync drift, and deployment risk assessment on every Pull/Merge Request.
* **CI Pipeline Workflow**:
  1. **`drupal-config`**: Executes `detect_config_drift` and `diff_active_vs_sync` to check if exported configuration files (`config/sync`) match active runtime configuration.
  2. **`drupal-config`**: Calls `analyze_config_impact` and `summarize_deployment_risk` to evaluate the impact of modified YML files (e.g. field deletion causing data loss, split configuration conflicts, missing dependencies).
  3. **PR Feedback**: Automatically posts a detailed markdown report to the PR/MR with risk scores (LOW, MEDIUM, HIGH, CRITICAL) and blocks merging if destructive configuration changes are detected.

### 1.2 Visual Regression Testing (`drupal-browser`)
* **Goal**: Automated visual audit of critical site pages before and after deployment using persistent Playwright sessions.
* **CI Pipeline Workflow**:
  1. **`drupal-browser`**: Launches headless Chromium session (`open_page_session`) and captures full-page snapshots/screenshots (`capture_full_page_screenshot`, `capture_page_snapshot`) of benchmark URLs (Homepage, User Dashboard, Checkout, Views listings) on standard viewport sizes.
  2. **Comparison & DOM Excerpting**: Compares visual outputs against baseline artifacts and uses `inspect_dom_excerpt` / `inspect_layout` to identify broken layouts, overlapping elements, or missing assets post-deployment.
  3. **Artifact Output**: Uploads side-by-side screenshot comparisons and layout diff summaries to the CI job artifacts.

### 1.3 Auto-Documentation Generator
* **Goal**: Automated maintenance of living codebase documentation (`ARCHITECTURE.md`, `ENTITY_SCHEMA.md`) during CI/CD builds.
* **CI Pipeline Workflow**:
  1. **`drupal-content`**: Runs `inspect_entity_types`, `inspect_bundles`, `inspect_fields`, and `inspect_reference_graph` to compile an updated structural map of content models.
  2. **`drupal-render`**: Uses `inspect_themes` and `inspect_sdc_components` to document active themes and UI components.
  3. **Git Sync**: Automatically updates documentation files in the repository if structural changes are merged into the main branch.

---

## 2. Additional Recommended CI/CD Verification Guards

### 2.1 Security & Permission Matrix Verification Guard (`permission-security-guard`)
* **Why it's essential**: Custom routing files (`*.routing.yml`) or controller endpoints often accidentally declare permissive access (e.g. `_access: 'TRUE'`) without authorization checks, exposing sensitive administration endpoints to anonymous users. In addition, raw SQL operations may concatenate variables without parameters.
* **CI Pipeline Workflow**:
  1. **`drupal-static`**: Parses all `*.routing.yml` files (`find_controller_handlers`, AST scan) to construct a comprehensive Route-to-Permission Matrix.
  2. **Security Audit**: Flags any public endpoints lacking explicit permission checks (`_permission`, `_entity_access`, `_custom_access`) or detecting unescaped string concatenations inside `db_query()`.
  3. **CI Gate**: Fails the pipeline if an unauthorized public route or SQL injection pattern is detected.
