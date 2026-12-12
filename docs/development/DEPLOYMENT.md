# Development deployment and recovery

This document sets the approved deployment requirements. Verify and rehearse the schema procedure in [Milestone 2](ROADMAP.md#technical-milestones) before deploying schema changes to any development environment. The [workflow](WORKFLOW.md) governs separate authorisation for deployment, recovery, and cleanup.

## Code-only changes

Use the approved `deploy-dev.sh` mechanism for runtime file changes with a verified compatible schema. Verify the source and target baseline, preserve original files, confirm deployed checksums and permissions, and run the scoped acceptance check. File rollback is code-only. Database recovery follows the migration procedure.

## Schema changes

1. Record the exact plugin commit, GLPI and database versions, managed schema state, and approved migration steps. Inspect the expected data and relationships before writes. Stop on a mismatched or unsupported baseline.
2. Quiesce plugin writers and automatic actions and wait for in-flight work to finish. Capture a consistent, access-controlled backup of database state and matching plugin code. Verify restore on disposable resources before deployment.
3. Apply versioned migrations in the rehearsed order. Check intermediate state and resume only from a verified migration boundary. Measure DDL lock impact before scheduling large installations.
4. Verify schema, row counts, and invariant snapshots for native IDs, issued references and timestamps, counters, configuration, and audit history. Re-enable writers only after the checks pass. Run the scoped smoke tests and retain sanitised evidence.

## Qualified runtime selection

Use the latest security-patched GLPI 12 release and security-maintained PHP and database packages. Review the [declared range, tested combinations and limitations](TEST_MATRIX.md#glpi-12-compatibility-policy-revision) and run the GLPI requirements command with the deployment's PHP binary. Configure the web root at GLPI's `public/` directory. Verify that web and CLI PHP have the required modules, reach the same supported database and use the intended configuration. Keep the private temporary directory and the historical automatic action available to the service account. Recheck gateway, PHP-FPM and database deadlines on representative resources. The tested conventional profile uses Apache 2.4.66 and PHP-FPM 8.5 with a 40-second request and proxy deadline. MySQL web coverage is limited to the documented smoke and reset checks. The official GLPI 12.0.3 image and sandboxed Chromium passed on the dedicated GitHub runner. The native-only Firefox comparison is deferred.

## Operating large numbering changes

Use the **reviewed candidate count** when scheduling a historical reservation or atomic reset. From alpha.2, the server enforces a 9,500-mapping ceiling for selected and combined all-type resets. This is a conservative operating restriction based on the M6-B lock measurements. Establish a lower site-specific operating bound when needed by rehearsing with representative resources, data, and request and lock deadlines. Use a maintenance window for supported resets. Keep native intake and other series administration quiet during review and confirmation. A stale plan requires a fresh preview.

Allow time for the complete transaction and possible rollback within the PHP, gateway and database time limits. Check the PHP temporary directory, database data and redo space, and the site backup before the operation. After a request deadline, check Audit Logs and active database transactions before retrying. A committed event and mapping establish success even when the client missed the response.

At one scheduled batch of up to 100 records per minute, large historical cohorts take hours to complete. Budget from the sealed count per type, verify that the GLPI CLI automatic action is running, and monitor progress and gaps. Budget separately for confirmation, which holds native eligibility and sequence locks while reserving candidates. Secure a maintenance window for large reservations and cancellations. Keep protected namespace, atomicity and historical reservations intact. [M6-B workload and evidence](TEST_MATRIX.md#m6-b-performance-and-scalability-verification)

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

The M5 default frequency was one minute and GLPI selected the mode when registering the task. The existing container scheduler processed Historical Numbering without manual execution after the owner selected CLI mode. Disabling the action leaves confirmed reservations and counters intact.

#### Production scheduling from 0.9.0-alpha.1

The plugin registers new tasks in CLI mode at a 60-second frequency with the native `CronTask::MODE_EXTERNAL` option. Both GLPI modes remain available to administrators. An existing task retains its full configuration on install or update, including mode, state, hours, frequency and log retention. Check HistoricalNumbering under Setup → Automatic actions.

Have the existing GLPI scheduler invoke `php /path/to/glpi/front/cron.php` every minute as the GLPI application user. Use the scheduler bundled with the deployment when it already makes that call. The runtime does not create a separate scheduler. An existing GLPI-mode task must be switched to CLI by the administrator to use the system scheduler. Confirm the task is enabled and observe an actual scheduled execution in its native log. [GLPI automatic actions documentation](https://help.glpi-project.org/documentation/modules/configuration/crontasks)

#### Internal version transition

GLPI 12.0.2 detects the change from `1.0.0-dev.5` to `0.9.0-alpha.1` as an update and marks the plugin To update. In an authorised, backed-up deployment, use the native plugin install/update command and then activate. This transition retains schema version 2. The disposable rehearsal preserved native IDs, references, populated audit history and administrator-selected scheduler settings. The current candidate upgrade procedure is below. [GLPI 12.0.2 plugin lifecycle source](https://github.com/glpi-project/glpi/blob/12.0.2/src/Plugin.php#L842-L882) · [M6-A fixture evidence](TEST_MATRIX.md#m6-a-review-and-focused-verification)

## Install or upgrade the 0.9.0-rc.3 candidate

The candidate requires GLPI 12.0.0 or later within the GLPI 12 major series. Use the latest security-patched GLPI 12 release. If you also need a core update, back up the application and database, quiesce writers, and follow the supported update procedure before installing the candidate. [GLPI upgrade documentation](https://glpi-install.readthedocs.io/en/latest/update.html)

- **Fresh install.** Place the verified package at `plugins/customnumbering`. As the GLPI application user, run `php bin/console plugin:install customnumbering --username="your-glpi-admin" --no-interaction`, then `php bin/console plugin:activate customnumbering --no-interaction`. Verify that schema 2 is ready, the four default sequences are disabled and the Historical Numbering action is registered. Enable and configure numbering before accepting live records.
- **Upgrade from published 0.1.1-beta.1 or an internal build.** Keep the plugin inactive during the file switch and migration. Retain a verified paired backup and capture the current native IDs, references, configuration and counters. Replace the complete inactive plugin directory with the verified package. Use the same native install and activate commands as for a fresh install. The published-beta upgrade imports the existing configuration in Advanced mode and preserves the native ID threshold. A ready schema 2 is validated with the existing configuration in place. When the installer registers new profile rights, it advances the affected profiles’ GLPI refresh timestamp so signed-in users load those rights on their next request. Compare protected data and verify the next allocation before restoring normal intake and scheduling.
- **Uninstall and reinstall.** Deactivate and use GLPI's native `plugin:uninstall customnumbering`. Custom Numbering retains its tables, issued references, configurations and counters. Reinstall and activate through the same native commands. Verify the retained data and CLI action before restarting writers. Apply the [recovery procedure](#recovery-boundary) if migration or preservation checks fail.
