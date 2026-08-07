# Drupal Sandbox MCP Server

Controlled-mutation sandbox for Drupal database snapshots and disposable clone lifecycles.

This is the only server in `mcp-forge` permitted to write to a database. Everything
it claims about isolation is enforced in code, not described in a tool description.

## Isolation model

A "disposable clone" is a **separate MySQL/MariaDB schema** on the same server as the
site database, created by `create_disposable_clone`:

- named `<live_db>_sb_<hash>` - the `_sb_` marker identifies sandbox ownership
- populated server-side (`CREATE TABLE ... LIKE` + `INSERT ... SELECT`), so the
  site's data is never written to disk to clone it
- fingerprinted against the connection it was created for (`sandbox_id`, database,
  host, port)

`restore_disposable_clone` and `destroy_disposable_clone` refuse any target that is
not recorded in the registry, does not carry the marker, fails the fingerprint check,
or is the site's own database. Drush cannot express this: every `drush sql:*` command
targets the configured connection, which is exactly the database that must not be
touched.

## Safety gates

Every mutating tool passes four independent gates before any DDL runs:

| Gate | Failure code |
|---|---|
| Explicit `confirm: true` | `SANDBOX_CONFIRMATION_REQUIRED` |
| Environment allowlisted | `SANDBOX_ENVIRONMENT_NOT_ALLOWLISTED` |
| Database host is local | `SANDBOX_REMOTE_TARGET_REJECTED` |
| Target is not production-named | `SANDBOX_PRODUCTION_TARGET_REJECTED` |

Restore and destroy add three ownership proofs: `SANDBOX_TARGET_UNVERIFIED`,
`SANDBOX_LIVE_TARGET_REJECTED`, `SANDBOX_FINGERPRINT_MISMATCH`.

Imported dumps are filtered for `USE` / `CREATE DATABASE` / `DROP DATABASE` /
`ALTER DATABASE` statements. A dump taken with `--databases` carries `USE \`live\`;`,
which would otherwise redirect the import into the site database past every gate above.

## Configuration

| Variable | Default | Purpose |
|---|---|---|
| `DRUPAL_SANDBOX_ALLOWED_ENVIRONMENTS` | `lando,ddev` | Environments where mutations are permitted. Bare `local` is excluded by default: its configured database could be anything. |
| `DRUPAL_SANDBOX_ALLOWED_HOSTS` | `127.0.0.1,localhost,::1` | Database hosts treated as local targets. |
| `DRUPAL_SANDBOX_RETENTION_HOURS` | `24` | Retention deadline reported by `inspect_sandbox_state`. |

## Tools

- `create_snapshot` - writes an opaque dump to the protected artifact area. Contents
  are never read or returned. Requires `confirm: true` because it extracts real site
  data to disk.
- `create_disposable_clone` - creates the isolated schema described above.
- `restore_disposable_clone` - resets the sandbox schema and reloads it from a snapshot
  or from the live database. Sandbox targets only.
- `destroy_disposable_clone` - `DROP DATABASE` on the sandbox schema plus artifact
  cleanup.
- `inspect_sandbox_state` - read-only. Reports ownership, fingerprint validity,
  timestamps, retention, and restore eligibility, each verified against the live
  server rather than echoed from the metadata file.

## Artifacts

Written to `<project_root>/artifacts/sandbox/`, directory mode `0700`, files `0600`.
The directory self-ignores via a generated `.gitignore` (`*`), because the dumps land
in the target Drupal project whose VCS configuration this server does not control.

## Limitations

- MySQL / MariaDB only. Other drivers are rejected explicitly rather than half-supported.
- Views are not copied by the server-side clone (base tables only); the skipped count
  is reported in `copy_result`.
- Dumps containing a `DELIMITER` directive (stored routines) are rejected rather than
  segmented incorrectly.

## Tests

```bash
php tests/run_smoke_tests.php
```

Covers dump segmentation, schema-redirect filtering, identifier safety, fingerprinting,
production detection, and retention. No database or `composer install` required.

## Install

```bash
composer install
```

Register via `mcp-servers-dev.json` (entry `drupal-sandbox`).
