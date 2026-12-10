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

### M3 proposed P7 deployment

1. Obtain approval for the exact reviewed runtime artifact and the P7 deployment window. Verify the installed plugin build, GLPI and database versions, and schema journal. Capture configuration, counters, references and timestamps, labels, operations, audit rows and profile grants. Quiesce plugin writers with native deactivation before taking the paired database and code backup. Verify recovery on a disposable copy.
2. If schema version 1 is ready, the M3 installer validates that schema and registers the native profile rights. If P7 is still on the published beta, apply the M2 migration procedure and preservation checks as part of the separately approved deployment. Stop on a partial journal, unexplained schema drift or preservation mismatch.
3. Stage the approved artifact and verify ownership, checksums and the archive allowlist before switching the inactive plugin files. The current code-only `deploy-dev.sh` refuses changes to `setup.php` and `hook.php`, which M3 changes. Use an owner-approved migration-aware file switch for this deployment. Run `php bin/console plugin:install customnumbering --force --no-interaction` as the GLPI application account.
4. Confirm the version 1 readiness marker and before-and-after invariants. Inspect native profile grants and approve delegation and audit-reader scope. Activate only after those checks, then run the owner browser checklist and record the result. A file-only rollback cannot restore rights or undo audited writes. Use the paired backup before new writes, or follow the forward recovery boundary after writes.

P7 deployment and database changes require separate owner approval. [M3 browser checklist](UI_ACCEPTANCE.md#m3-owner-browser-checklist)


### M4 isolated browser fixture deployment

M4 uses schema version 1 and adds the native series-management profile right. Rehearse installation and write tests on a disposable database copy in the existing isolated fixture. Keep the copy separate from the owner's browser endpoint.

1. Check the authorised baseline, fixture container and database identity, schema readiness, and installed runtime checksums. Snapshot native IDs, plugin tables, reference uniqueness, and existing profile grants.
2. Deactivate the plugin and capture a paired runtime and database backup. Verify the staged runtime inventory, including the native password prompt template. Install the files under the GLPI application account and run the native forced plugin install to register the right. Keep the plugin inactive until installation succeeds.
3. Reactivate and compare the protected snapshots and installed file checksums. Verify the expected series grants and existing grants. Smoke-test Configuration, Operations, and Audit Logs on the owner endpoint. Run write scenarios on the disposable copy.


### M4-R1 schema version 2

Use the fixture procedure above for the additive version 2 migration. Deactivate and capture a paired code and database backup before upgrading. Validate the old storage and the empty reset-mapping table before publishing schema version 2. A verified interrupted checkpoint with version 1 and an empty mapping table can retry the native install. Check that native IDs, existing references, configuration, counters, existing series, reservations, audit rows and both unique indexes match the preflight snapshot. Use paired rollback before any new reset commits. After a commit, use forward recovery that accounts for the recorded old-to-new mappings.


### M5 automatic action

M5 uses schema version 2 and requires the native forced plugin install to register the Historical Numbering profile grant and HistoricalNumbering automatic action. Native administrator profiles receive the new grant on first registration. Existing grants and task configuration are retained on reinstall. Verify the registered action under Setup → Automatic actions.

The default frequency is one minute in GLPI's configured automatic-action mode. Use the native automatic action controls to run a batch on the owner fixture. Disabling the action leaves confirmed reservations and counters intact. Confirm the action, new grant, protected data hashes and preview before handing off for browser testing.

#### Recommended production scheduling

Configure HistoricalNumbering in CLI mode with a
one-minute frequency and ensure the GLPI cron scheduler
is running.

On the isolated owner fixture, the existing container
scheduler successfully processed historical numbering
without manual execution after selecting CLI mode.

No additional host cron service or worker container
was required. Preserve existing administrator-selected
automatic-action settings on reinstall.

Verify fresh-install defaults and document scheduler
requirements during M6 release verification.
