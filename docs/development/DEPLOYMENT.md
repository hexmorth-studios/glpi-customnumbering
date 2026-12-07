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

### M2 database deployment

1. Verify the approved artifact and its checksum. Record the installed plugin version, GLPI and database versions, schema journal if present, and the exact database and application identity. Confirm that permissions and capacity cover additive DDL and the reference index build. Take pre-change snapshots of the three beta tables, native item IDs and timestamps, stored labels, and any existing audit and operation rows.
2. Deactivate Custom Numbering using GLPI's native plugin command under the authorized application account. Quiesce web, CLI, and automatic-action writers that can touch its tables. Wait for in-flight transactions to finish. Preserve the installed plugin files and the GLPI configuration and encryption key required to restore the database. Make a consistent, private backup. Restore the paired baseline on a separate disposable GLPI instance and compare snapshots before proceeding.
3. Install the approved plugin files into the inactive target. Run `php bin/console plugin:install customnumbering --force --no-interaction` under the GLPI application account. Retain the exit status and sanitised diagnostics. Schema version 1 progresses from the journalled legacy bootstrap through the additive DDL checkpoint to atomic import. MariaDB can commit each DDL statement separately. The references index requests online index creation, which still needs metadata locks. Schedule it for a maintenance window and measure lock waits, runtime, and disk impact on a representative copy before a large deployment.
4. Confirm the journal is `ready` at version 1, the four active series resolve, and the two original reference uniqueness constraints still exist. Compare native IDs, reference text and timestamps, counters including the exhaustion sentinel, labels, and applicable audit and operation records against the baseline. Confirm fresh defaults or beta mode and attribution as applicable. Activate the plugin only after these checks. Verify an authorised configuration save and a synthetic new reference through the scoped smoke test.
5. If the install is interrupted in `legacy` or `ddl`, keep writers inactive. Compare the private snapshot and journalled schema to the expected boundary. For a verified additive checkpoint with unchanged protected data, rerun the same install command and then verify again. Stop on schema drift, an unsupported version, or any preservation difference. Use the restored paired baseline only before post-upgrade writes, with separate recovery authorisation. After any M2-era writes, use forward recovery or an owner-reviewed reconciliation that preserves them.

The M2 rehearsal used a published beta backup restored with matching code and verified a retry after MariaDB stopped the migration connection while it was waiting on reference table DDL. No development deployment is implied by that fixture result.
