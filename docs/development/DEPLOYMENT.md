# Development deployment and recovery

This document sets the approved deployment requirements. Verify and rehearse the schema procedure in [Milestone 2](ROADMAP.md#technical-milestones) before deploying schema changes to any development environment. The [workflow](WORKFLOW.md) governs separate authorisation for deployment, recovery, and cleanup.

## Code-only changes

Use the approved `deploy-dev.sh` mechanism for runtime file changes with a verified compatible schema. Verify the source and target baseline, preserve original files, confirm deployed checksums and permissions, and run the scoped acceptance check. File rollback is code-only. Database recovery follows the migration procedure.

## Schema changes

1. Record the exact plugin commit, GLPI and database versions, managed schema state, and approved migration steps. Inspect the expected data and relationships before writes. Stop on a mismatched or unsupported baseline.
2. Quiesce plugin writers and automatic actions and wait for in-flight work to finish. Capture a consistent, access-controlled backup of database state and matching plugin code. Verify restore on disposable resources before deployment.
3. Apply versioned migrations in the rehearsed order. Check intermediate state and resume only from a verified migration boundary. Measure DDL lock impact before scheduling large installations.
4. Verify schema, row counts, and invariant snapshots for native IDs, issued references and timestamps, counters, configuration, and audit history. Re-enable writers only after the checks pass. Run the scoped smoke tests and retain sanitised evidence.

## Recovery boundary

If verification fails, keep writers quiesced and preserve the failed state for diagnosis. Before new writes, restore the verified paired baseline only under the approved recovery procedure. Once reference assignments, reservations, or audit events have committed, use forward recovery or an explicitly reviewed reconciliation that preserves them. Retain backups and evidence under the [security and retention model](SECURITY_MODEL.md). Authorise disposal separately.
