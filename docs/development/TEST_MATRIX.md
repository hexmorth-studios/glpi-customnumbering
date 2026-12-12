# Test matrix

The existing coverage starts from the DWI-04A inventory and includes later regressions. Use the approved baseline and runtime for each task. Retain GLPI 12.0.2 and MariaDB 11.8 for beta regression and verify the supported patched GLPI build for release. Use freshly provisioned disposable resources for integration. Record the PHP runtime and observed results for each run.

| Script (under tests/, .php) | Tier | Prerequisites / effects |
|---|---|---|
| ConfigurationConflictPolicyTest | Quick | standalone |
| ConfigurationLockPolicyTest | Quick | standalone |
| ConfigurationPageTest | Quick | standalone with temporary GLPI stubs |
| ConfigurationValidatorTest | Quick | standalone |
| CounterPolicyTest | Quick | standalone |
| OperationIntentTest | Quick | Standalone M1 binding, expiry, single-use and bypass checks |
| ReferenceEligibilityPolicyTest | Quick | standalone |
| ReferenceFormatterTest | Quick | standalone |
| TicketColumnLabelTest | Quick | standalone |
| TicketHeadingReferenceTest | Quick | standalone |
| CreationHookErrorHandlingTest | Runtime | GLPI boot; temporarily substitutes globals in process |
| CreationHookHandlerTest | Runtime | GLPI boot; synthetic object and hook registration checks |
| RecordTypeResolverTest | Runtime | GLPI boot; synthetic objects |
| ConfigurationStoreIntegrationTest | DB committed | Empty plugin tables, named scratch DB, GLPI_CUSTOMNUMBERING_SCRATCH_DB_TEST=ALLOW_COMMITTED_WRITES; commits changes |
| ConfigurationPostAssignmentIntegrationTest | DB committed | Run after store fixture in same disposable DB; 2 configs/2 counters/0 references; host db and matching scratch DB name; GLPI_CUSTOMNUMBERING_POST_ASSIGNMENT_TEST=ALLOW_SCRATCH_WRITES; leaves a reference |
| ReferenceAllocatorIntegrationTest | DB rollback | Four enabled configs and sequences, zero references; outer transaction and snapshot checks |
| ReferenceEligibilityIntegrationTest | DB rollback | Four configs/counters, at least two references, Ticket 2 INC-000001 and Ticket 3 TEST-000002; outer transaction and snapshot checks |
| ReferenceTabTest | Fixture | Ticket 2 INC-000001, Ticket 1 unnumbered; query/read assertions after GLPI boot |
| ConcurrentSaveWorker | Worker | TEST-A-/TEST-B- arguments, .GLPI-T4-start signal; committed configuration writes; dedicated controller |
| ReferenceAllocatorConcurrencyWorker | Worker | Roles A/B, .GLPI-029-P3-release-A signal, outer transactions; dedicated controller |

## M1 security fixture

Install the existing beta plugin and copy `tests/fixtures/m1` into a disposable GLPI 12.0.2 fixture as the companion plugin `cnm1proof`. Install and activate both through the native plugin console in that fixture. The companion hook has no schema installation. The fixture-only CLI helper registers its native profile grants and users in the named M1 scratch database after checking the database and active fixture plugin.

Use the approved GLPI test and MariaDB images already present on the server. The HTTP harness expects dedicated `cn-m1-glpi` and `cn-m1-db` containers on the internal `cn-m1-net` network and named `cn-m1-glpi-data` and `cn-m1-db-data` volumes. The database alias is `db`, and the scratch database is `glpi_customnumbering_scratch_m1`. The harness validates image identities, network and volumes before issuing requests. Generate unique synthetic passwords for `admin`, `audit`, `scoped`, `denied` and `external` in a private JSON file. Pass the JSON on standard input to the fixture's `fixture-state.php seed` with `GLPI_CUSTOMNUMBERING_M1=ALLOW_FIXTURE`.

The external path uses [the fixture Apache configuration](../../tests/fixtures/m1/external-httpd.conf) and a private htpasswd file with the synthetic external user. Apache sets `REMOTE_USER` only after its own password check. Keep both endpoints inside the fixture network or a private owner tunnel. Run `python3 tests/fixtures/m1/http-checks.py --glpi-image <approved-local-image> <private-fixture-password-file>` from the Docker host. The harness checks native HTTP responses and compares before-and-after state. It does not execute the browser's replay JavaScript. See the [owner browser checklist](UI_ACCEPTANCE.md#m1-owner-browser-checks) for that step.

The M1 run passed 44 PHP syntax checks and all ten quick scripts, including 17 intent assertions, on PHP 8.5.4. The isolated GLPI 12.0.2 and MariaDB 11.8.9 HTTP fixture passed 58 checks on PHP 8.5.12. The native runtime, allocator, eligibility, reference tab, configuration store and post-assignment scripts all passed on isolated fixtures. The legacy worker scenarios require their dedicated controllers and were not run. The owner reported 23/23 [browser checks](UI_ACCEPTANCE.md#m1-owner-browser-results).

## M2 migration fixture

`tests/StorageUpgradeTest.php` runs under GLPI 12.0.2 on named, isolated M2 scratch databases. It checks the DB host and schema and requires `GLPI_CUSTOMNUMBERING_M2=ALLOW_SCRATCH_WRITES`. Install the published beta artifact and verify its published checksum before the `seed-beta` and `snapshot` phases. Deactivate the beta and retain a consistent database backup and matching code. Restore the backup separately and compare the protected snapshot before trying the M2 upgrade. Run `partial` after interrupting the migration at an additive DDL boundary, then `upgraded` and `snapshot` after resuming through the normal GLPI install command. On an independent fresh database, run `fresh` and `history`. Run `verify-history` after reinstalling to check retained operations and audit. Run `mode-edits` on that populated fixture to verify all three modes and the lock boundary. The history phase inserts synthetic data directly to exercise the read contracts.

Observed results include the checksum-verified beta upgrade, restored baseline equivalence, a terminated database connection at the reference DDL boundary, successful retry, and matching protected snapshots. Fresh native install and activation passed. All nine plugin table data sets matched across native uninstall and reinstall. The quick suite and the three GLPI runtime regression scripts passed. M2-C ran all five legacy database scripts and both two-process worker scenarios in isolated fixtures. Both concurrent configuration saves committed with the expected revision advances and consistent series and counter state. One allocator was observed waiting on the sequence row lock. Both allocators returned the same reference, the repeat was idempotent, and rollback preserved the starting state. An initial save fixture had an overlapping prefix. The existing policy rejected both writes with matching before-and-after state, and both saves passed with distinct fixture prefixes. [M2 acceptance evidence](UI_ACCEPTANCE.md#m2-observed-evidence)

Owner acceptance is **PASS — QUALIFIED** for the tested GLPI 12.0.2 and MariaDB 11.8.9 fixtures. Large-table migration impact, other database versions and final product rendering remain unverified.

## M3 application fixture

`tests/fixtures/m3/http-checks.py` uses the Python standard library and the existing M1 HTTP client. It checks the named disposable fixture, local image identity, internal network and mounts before requests. The guarded `state.php` prepares synthetic native users and records and supplies database snapshot comparisons. Provide passwords from a private fixture file. The tests cover native login and password replay, tab permissions, CSRF rejection, all modes, escaped rejected forms, locked and exhausted states, real reference searches and detail tabs, operation status, and audit filters and pagination. The HTTP client checks rendered HTML and response behaviour. The owner browser checklist covers interactive JavaScript, visual alignment, media-query reflow and accessibility. [M3 acceptance evidence](UI_ACCEPTANCE.md#m3--configuration-audit-and-main-ui)

The final M3 fixture used GLPI 12.0.2 and MariaDB 11.8.9. Native profile edits granted and then revoked Audit Logs access. Simulated audit-table unavailability produced a safe audit error and rolled back a configuration write, with the fixture restored afterwards. Independent M2-to-M3 installation and activation left the protected plugin-table dump and native ticket snapshot byte-identical. CSS badge pairs measured 9.17:1 to 9.97:1. Browser rendering checks remain separate.

For M3-R1, run the existing fixture HTTP harness with `--owner-retest` to reuse the seeded accounts and records while preserving numbering and label settings. This mode exercises rejected submissions, a label save with the existing values, and audit filter boundaries using a rolled-back database transaction. It skips reseeding, changes to series enablement, and deliberate series unavailability.

M3-R1 passed 54 PHP syntax checks, JavaScript syntax checks, 10 standalone scripts, 3 GLPI runtime scripts and 55 HTTP and database fixture assertions. The timestamp regression checked alternate GLPI preferences and the inclusive dates across both daylight-saving transitions. The in-place deployment used the existing M3 volumes and verified the protected data and asset checksums. [M3-R1 acceptance evidence](UI_ACCEPTANCE.md#m3-r1-observed-evidence)

## v1.0 verification

Retain all listed coverage. Add the following checks under the independently authorised [milestones](ROADMAP.md#technical-milestones). Record actual test outcomes and distinguish standalone, database-backed, and owner browser evidence.

Use the [visual acceptance checklist](UI_ACCEPTANCE.md) for UI-specific criteria, methods, and evidence. Quick checks on the existing code and review of the approved concept are separate from acceptance of the future interface.

| Area | Evidence |
|---|---|
| Permissions and step-up | Automated checks for fallback, bypass, replay, expiry, and revoked rights. Browser checks for verified native password confirmation and denial for unsupported methods. |
| Upgrade and recovery | Disposable fresh and published-beta fixtures. Verify native IDs, references, counters, labels, and audit history. Exercise interrupted migration, recovery, and uninstall/reinstall. |
| Configuration and audit | Standalone policy coverage, transactional database checks, and browser verification for validation, retained values, editability before first issue or reservation, locked settings, and audit filtering. |
| Reset Numbering and Start New Series | Verify selected-type and all-type resets, numbered and unnumbered records, same-prefix reuse, different widths and starts, reservation and capacity checks, deleted/template exclusion, independent counters and locking. Observe concurrent creation at the native range lock, stale replay, and complete rollback on an interrupted connection and write failures. Compare native IDs and audit mappings. Re-run distinct-prefix and reference-preservation checks for Start New Series. |
| Historical jobs | Compare preview and assigned ranges. Test all four types, continued live numbering, the migrated beta exception, stale plans, duplicates, pauses, retries, and cancellation. |
| Interface and display | Owner browser tests for the exhaustion preview, heading and status badge spacing and contrast, consistent references, native links and search, and GLPI light and dark themes. |

### M5 historical fixture

Run the guarded M5 HTTP harness on a disposable copy of the isolated browser fixture with the staged plugin installed. It seeds numbered and unnumbered native records across all supported types and reserves a cohort spanning three batches. It verifies fresh native confirmation, simultaneous reservation attempts, live allocation, cursor recovery after a terminated connection, partial progress, permission revocation, skip outcomes, cancellation, and the native automatic action. Chromium checks the preview and Operations in both themes. Re-run M4 lifecycle and native sorting regressions on the guarded copy.

The M5 run passed 78 historical assertions, including a completed three-batch cohort and a successful native automatic-action invocation. The existing M4 regression run passed 113 lifecycle checks, 25 sorting checks and the three native ID restoration browser checks. See the [M5 acceptance evidence](UI_ACCEPTANCE.md#m5-observed-evidence) for the verified versions and browser coverage.

## M6-A review and focused verification

**10 December 2026.** The review identified one High plugin finding that required an owner scope decision. M6-A-R1 implements the approved policy below. The owner accepted M6-A and M6-A-R1 as PASS — QUALIFIED on 11 December 2026. The release preparation branch is based on `d5dd98bfd3a4ef99b89d86467b92eb1f02fecca2` and carries internal build `0.9.0-alpha.1` at schema version 2.

Reviewed the admin endpoints, native profile and entity checks, session intent and expiry, GLPI password verification and CSRF handoff, validated and escaped input and output, search and detail display, audit, install and migration, and publication inventory. Reviewed reference and counter invariants, lock ordering and transactions across live creation, configuration, Reset Numbering, Start New Series, and Historical Numbering. The latter review included eligibility changes, reservation lifecycle, failure and retry, and audit mappings.

The SQL paths use prepared values, DBAL criteria, or explicitly validated identifiers and literals. The template, PHP and browser paths use contextual escaping or text-only DOM updates, and the password strategy delegates verification to GLPI. Successful writes and their audit events share a transaction. M1, M3, M4 and M5 retain the HTTP and browser evidence for native CSRF, fallback denial, replay and stale intent, direct routes, permission grants, interrupted transactions, and audit visibility. [Security and audit model](SECURITY_MODEL.md) · [Acceptance evidence](UI_ACCEPTANCE.md)

### Findings

| Severity | Component and evidence | Disposition |
|---|---|---|
| Critical | The scoped review found no confirmed Critical plugin defect. | Open dependency and release gates still apply. |
| High | **Selected Reset Numbering could reassign a reference from another type.** A disposable fixture preview mapped an Incident-attributed reference into a Request-only reset after the native ticket's reclassification, even with an outstanding Incident historical operation. The baseline planner added the reference to the replacement set because it used current classification for eligibility. | **Corrected in M6-A-R1.** The owner approved selected-scope preservation. Both directions and all-type behavior are covered in the [remediation evidence](#m6-a-r1-reset-scope-remediation). |
| High | **Account validity was missing from live authorization.** In the baseline fixture, expiring a still-enabled approving account left a pending historical job eligible to process. GLPI checks the account's validity window at login. | **Corrected.** Persisted authorization now applies the same date conditions on protected series, historical, Operations and Audit Logs paths. The worker pauses and records approval revocation with the candidate and cursor intact. [GLPI 12.0.2 session source](https://github.com/glpi-project/glpi/blob/12.0.2/src/Session.php#L171-L185) |
| High | **GLPI 12.0.2 platform exposure.** Upstream GLPI 12.0.3 fixes five High security issues affecting core functionality. GLPI and PHP are runtime dependencies. The plugin ships no Composer or npm dependency tree. | **Release environment gate.** Retain 12.0.2 for baseline regression. Qualify the target runtime using a patched GLPI patch release, vendor-supported PHP security updates and a patched database build. The fixture used Ubuntu PHP `8.5.4-0ubuntu1.8`, which includes the vendor backports for the critical PHP issues fixed upstream in 8.5.12. [GLPI release](https://github.com/glpi-project/glpi/releases/tag/12.0.3) · [Ubuntu PHP notice](https://ubuntu.com/security/notices/USN-8948-1) · [MariaDB maintenance releases](https://mariadb.org/mariadb-server-12-3-11-8-11-4-and-10-11-q4-2026-maintenance-releases/) |
| Medium | **Lock duration and memory.** Reset preview and confirmation rescan the cohort. The reset retains all old reference IDs in PHP and materializes chunk arrays. Historical confirmation spools results, locks the native range and all sequence rows, then inserts one candidate per statement inside the reservation transaction. Cancellation updates every pending candidate in one statement. Incident and Request use the same native Ticket table. The namespace advisory lock also serializes unrelated GLPI databases on the same MariaDB server. | Benchmark lock waits, transaction duration, peak memory, private temp disk, statement count and live allocation latency in M6-B. Evaluate indexes and bounded processing from the results before changing the approved atomic behavior. |
| Medium | **History and namespace query cost.** Namespace verification scans retained series and confirmed reservations and compares ranges per row. Operations and series statistics count assignments and candidates. Audit date filtering applies a function to the stored timestamp. | Inspect query plans with long retained history and test filter, preview and queue latency in M6-B. |
| Medium | **Start New Series expiry timing.** The writer checks the intent after taking locks. Its namespace validation then runs before writes with no second expiry check. Reset and Historical reservation recheck after planning. | Assess applying the same immediate pre-write expiry check and add a focused timing regression. |
| Medium | **Failure logging and audit growth.** Allocation's diagnostic logger includes raw exception messages that can contain database details. Authenticated route rejections append audit rows and the approved policy retains them indefinitely. | Assess structured diagnostics with stable codes and check operational log access, audit growth and retention procedures before release. |
| Low | **Legacy implementation and GLPI integration contracts.** The legacy Reference Tab class is packaged and covered by an older fixture but is unregistered in the current setup. The native-list presentation integrates with GLPI's search controller and browser DOM. Several comments still describe creation hook registration as inactive. | Confirm the GLPI integration in the release matrix. Defer obsolete-class and comment cleanup until their historical fixture contracts are no longer needed. |
| Informational | GLPI accepts CLI mode at task registration. An explicit CLI default makes fresh background execution independent of browser traffic when the GLPI scheduler is running. | New registration uses CLI at one minute. The unchanged existing row was verified in the transition. [Scheduler and native transition](DEPLOYMENT.md#m5-automatic-action) |

### Observed verification

| Check | Observed outcome |
|---|---|
| PHP syntax and standalone regression | `bash scripts/test-quick.sh` passed lint for all 68 tracked PHP files, 10/10 standalone scripts and the Git archive inventory. The new regression passed a separate `php -l`. |
| Candidate package and publication controls | A private working-tree archive matched the 45-file runtime and notices allowlist byte for byte. All entries were regular files. The inventory and common secret signatures check excluded fixture, development and local artifacts. CI uses the pinned Checkout action, read-only contents permission and no persisted checkout credentials. The internal and published versions are labelled separately. [Checkout release](https://github.com/actions/checkout/releases/tag/v7.0.1) |
| Database authorization regression | `AdminAccessValidityIntegrationTest.php` failed at account expiry on the M5 baseline. All five checks passed on candidate builds in disposable GLPI 12.0.2 and 12.0.3 with Ubuntu PHP `8.5.4-0ubuntu1.8` and MariaDB `11.8.6-5ubuntu0.1`. A paused batch kept its candidate, reference state and cursor and recorded the approval-revoked audit event. |
| GLPI runtime | Three existing scripts passed on GLPI 12.0.3 for record type resolution, creation hook registration and allocation error containment. The transition fixture also allocated one reference per type and a repeat returned the identical value for each. |
| Version transition and preservation | Native GLPI 12.0.2 listed the baseline Enabled, detected the lower metadata version as To update, and returned to Enabled after `plugin:install customnumbering` and `plugin:activate customnumbering`. Snapshots matched for all ten plugin tables, four synthetic native records, four references, eight audit events, four counters and series, 32 rights rows and the full scheduler row. Existing scheduler mode GLPI, 300-second frequency, hours and log retention survived. Operations, candidate and reset-mapping tables were empty in this transition sample. Previous populated preservation evidence and final lifecycle verification remain applicable. |
| Fresh registration and automatic processing | A separate GLPI 12.0.3 database installed and enabled the alpha at schema version 2. HistoricalNumbering was in CLI mode at 60 seconds with both modes allowed. The unforced native command `php front/cron.php HistoricalNumbering` completed one pending candidate, recorded the assigned reference and audit event, and preserved the native ID. A repeat preserved the same protected data. |

The database regression expects an installed, active plugin on a disposable GLPI fixture using a private MariaDB socket and an idle queue. Use `GLPI_CUSTOMNUMBERING_M6A=ALLOW_SOCKET_FIXTURE` and `GLPI_CUSTOMNUMBERING_M6A_ROOT` set to the disposable GLPI root. The permitted scratch databases are `cn_m6a_transition` and `cn_m6a_fresh`. The test rolls back its synthetic data and permission-date changes.

### Retained qualifications

- M0 configuration regression and UI concept acceptance remain recorded. M1 full-page local password confirmation remains the accepted path. Panel handoff was unverified, and unsupported authentication methods stay gated by design. M2-C subsequently covered the legacy two-process workers.
- M2 large-table DDL and migration impact remain unmeasured. The alpha transition exercised an already-ready version 2 schema. Published-beta upgrade, backup and restore, interruption, populated reset mappings and reservation preservation, uninstall/reinstall, and the supported GLPI and database matrix belong to final lifecycle verification. Include fresh and existing task settings in M6-D. MySQL is unverified.
- M3 owner-confirmed visual changes remain accepted. Final browser qualification still includes remaining scenarios for both themes, responsive zoom, keyboard and screen-reader use, and loading feedback. M4 individual resets, Start New Series, native sorting and restoration are owner-accepted, with all-type and other unconfirmed scenarios carried forward. M5 owner acceptance includes the unattended CLI run. Preserve the individual browser qualifications and final UI-AC-35 through UI-AC-38. [Historical acceptance and final checklist](UI_ACCEPTANCE.md#m6--final-visual-and-functional-verification)
- The focused run did not repeat browser or concurrency suites, soak tests, the published beta lifecycle or Marketplace checks. The existing owner fixture, historical environments and production runtimes were outside the fixture work.

### M6-A-R1 reset scope remediation

**11 December 2026.** Run `tests/ResetReclassifiedIntegrationTest.php` only on a fresh, disposable GLPI 12.0.3 database with the alpha installed and active. Set `GLPI_CUSTOMNUMBERING_M6A_ROOT` to the fixture GLPI root and `GLPI_CUSTOMNUMBERING_M6AR1=ALLOW_FRESH_SOCKET_FIXTURE`. The guard requires the empty `cn_m6a_fresh` fixture on a private MariaDB socket. This test commits synthetic records and reset history. All 33 checks passed. The script starts at the verified-intent boundary. The M4 HTTP harness covers native confirmation and replay.

| Check | Observed outcome |
|---|---|
| Native reclassification and both selected reset directions | Native Ticket updates retained the same reference rows and attribution in both directions. Retried live allocation preserved the target counters. With an outstanding historical job in each original series, the destination reset rebuilt one eligible record and excluded one cross-type record. Protected references, unaffected counters, native rows and reservations matched the pre-reset snapshots. |
| Counts, namespace and audit | Each selected preview and success event reported one mapped record and one excluded record. The preview and audit retained the preservation reason and the exclusion used no sequence number. A tight proposal fit the single included record and exactly one next live value. A proposed range overlapping the excluded issued reference was rejected in both directions. |
| Historical and all-type guards | Historical previews and reservations for both types excluded the already-numbered cross-type ticket. An outstanding operation in either type blocked the all-type preview. A job opened after an all-type preview also blocked transactional confirmation. An unblocked all-type reset reassigned both tickets to their current native types and retained the original series in the audit mappings. Native rows, reference identities and reservation rows were preserved. The all-type preview rejected reuse of a cancelled historical reservation. |
| Transactional revalidation | Changing native classification or an excluded record's stored series attribution after preview rejected the sealed reset. The writer preserved the full protected snapshot taken immediately before each rejection. |
| M4 regression | The reset HTTP suite passed 117 checks and native sorting passed 25. Native password replay rejected a ticket reclassified after preview, and Audit Logs displayed the exclusion count and reason. Reset coverage also included atomic rollback, racing confirmations, native creation behind the range lock, mapping pagination and Start New Series. Sorting coverage included all three native list views, two pages in both directions, reference filtering and numeric ID links. |
| M5 regression | All 78 Historical Numbering HTTP and worker checks passed, including simultaneous confirmations, bounded native processing, interrupted batches, retry, live allocation contention, pause and resume, grant revocation, cancellation, and the migrated beta threshold. |
| M6-A retained checks | `bash scripts/test-quick.sh` passed all ten standalone scripts and lint for 68 tracked PHP files. The new integration test was linted separately. All five account-validity checks and the three native runtime scripts passed. |

The remediation used GLPI 12.0.3, Ubuntu PHP `8.5.4-0ubuntu1.8` and MariaDB `11.8.6-5ubuntu0.1` on fresh socket-only fixtures. The HTTP harnesses used the existing assertions with their fixture paths and transport adapted to a private loopback GLPI server. Internal plugin version remains `0.9.0-alpha.1` and storage schema remains version 2. Release qualification still requires the approved security-patched platform and compatibility matrix, M6-B workload and contention checks, final lifecycle and browser/accessibility verification, packaging and Marketplace checks, and owner acceptance.

## M6-B performance and scalability verification

**11 December 2026.** The owner authorised the 100, 10,000 and 100,000 record workloads after accepting M6-A and M6-A-R1 as PASS — QUALIFIED. The benchmark used the working tree on `d5dd98bfd3a4ef99b89d86467b92eb1f02fecca2`, including the retained hardening and reset corrections. The optional million-record run was outside the approved scope.

### Fixture and reproduction

Run the original M6-B workload with the retained alpha.1 baseline. Alpha.2 deliberately rejects the oversized resets in that workload. Use the focused M6-B-R1 harness for the new boundary.

- Use a fresh private GLPI 12.0.3 installation per size. Use its installed alpha.1 plugin and ready schema 2. The fixture automation requires the `cn_m6b_perf` database, a MariaDB instance with networking disabled, and matching private `db/` and `run/db.sock` paths beside the GLPI root. Configure the fixture PHP launcher to use that socket, a private session directory and private temporary storage. Serve the same GLPI root on loopback for the HTTP checks.
- Set `GLPI_CUSTOMNUMBERING_M6B=ALLOW_DISPOSABLE_BENCHMARK`, `GLPI_CUSTOMNUMBERING_M6B_ROOT` to the private GLPI root, and `GLPI_CUSTOMNUMBERING_M6B_PHP` to its adjacent `php` launcher. Using that launcher, run `tests/fixtures/m6b/workload.php info` and `seed <size>`. With Python 3 run `tests/fixtures/m6b/http-checks.py --port <loopback-port> --seed <size> --stage lists`. Run the PHP fixture with `benchmark <size>` within a bounded watchdog, then the HTTP harness with `--stage history` and the PHP fixture with `plans`. Retain JSONL, errors and fixture limits outside the repository. Verify the completed size and all checks before proceeding to the next fresh fixture.
- Seed 60% Incident, 25% Request, 10% Change and 5% Problem. Issue references to roughly one fifth of each origin type, mark every twentieth record within each type deleted, and reclassify every fiftieth eligible numbered ticket from each origin. The harness also creates real native Ticket records for controls and load, cancels a confirmed historical range, and deletes one reserved incident before processing it. The operation counts below include eligible control and live records where applicable.
- The test VM exposes four QEMU vCPUs and 5.3 GiB RAM. Test processes shared two pinned vCPUs and ran at nice 10. PHP had a 256 MiB memory limit per process. The private server had a 1.5 GiB virtual address-space ceiling, 128 MiB InnoDB buffer pool, 32 MiB redo log, durable commit setting `innodb_flush_log_at_trx_commit=1`, 12 connections, 16 MiB temporary table limit and 30-second InnoDB lock wait. The fixture starts only with at least 8 GiB spare filesystem capacity and about 0.9 GiB available system memory, and uses a 2 GiB checkpoint budget and a 15-minute workload watchdog. The benchmark used a single native creation worker plus one numbering operation. The host filesystem cache was shared.
- The isolated runtime was GLPI 12.0.3, Ubuntu PHP `8.5.4-0ubuntu1.8` and MariaDB `11.8.6-5ubuntu0.1`. After the 10,000 workload and its checks completed, the disposable MariaDB process hit the virtual allocation cap during fixture turnover. For 100,000 it was restarted with one thread per connection, four cached threads and two malloc arenas under the same resource ceiling. This is a fixture configuration change. GLPI's official listing still showed 12.0.3 as the latest security release during this run. Check vendor-supported PHP and database security revisions again before final qualification. [GLPI releases](https://github.com/glpi-project/glpi/releases) · [Ubuntu PHP notice](https://ubuntu.com/security/notices/USN-9185-2) · [Ubuntu MariaDB notice](https://ubuntu.com/security/notices/USN-8536-1) · [MariaDB upstream maintenance releases](https://mariadb.org/mariadb-server-12-3-11-8-11-4-and-10-11-q4-2026-maintenance-releases/)
- The PHP timings start inside the application after GLPI boots. Sensitive writers start at the verified-intent boundary and still execute native row locks, live authorisation and intent revalidation. The HTTP timings cover login-backed GLPI pages and mapping review. They record first request and three repeats. InnoDB lock deltas include the writer and native requests on this isolated server. Allocated table bytes are InnoDB estimates. The 60-second estimates assume one automatic action invocation each minute and a continuously eligible queue.

### Measured results

All sizes completed the database-backed integrity checks. Counts are actual operations, listed in Incident / Request / Change / Problem order where applicable.

| Seed population | Historical candidates by type | Selected Incident reset, mapped / excluded | All reset mapped by type | All reset pages |
|---:|---|---:|---|---:|
| 100 | 61 / 19 / 8 / 4 | 110 / 1 | 119 / 25 / 10 / 5 | 2 |
| 10,000 | 4,516 / 1,875 / 750 / 375 | 5,635 / 50 | 5,693 / 2,445 / 950 / 475 | 96 |
| 100,000 | 45,016 / 18,750 / 7,500 / 3,750 | 55,855 / 500 | 56,363 / 24,450 / 9,500 / 4,750 | 951 |

#### Historical Numbering

| Seed | Incident preview / scan SQL | Reservation by type, seconds | Concurrent Incident reservation / row lock wait | Cancellation |
|---:|---:|---:|---:|---:|
| 100 | 3.4 / 0.5 ms | 0.024 / 0.013 / 0.013 / 0.008 | 0.032 s / 0.002 s | 0.006 s |
| 10,000 | 23.9 / 17.0 ms | 0.831 / 0.346 / 0.139 / 0.072 | 0.928 s / 0.881 s | 0.150 s |
| 100,000 | 200.5 / 159.7 ms | 8.148 / 3.804 / 1.335 / 0.706 | 8.975 s / 8.819 s | 1.618 s |

| Seed | Candidates processed | Median / p95 per full batch | Active work, including native launch | Direct worker rate | Normal schedule estimate |
|---:|---:|---:|---:|---:|---:|
| 100 | 92 | Partial batches only | 0.402 s | 787 records/s | 4 min (4 batches) |
| 10,000 | 7,516 | 71.2/94.7 ms | 5.863 s | 1,343 records/s | 1 h 17 min (77 batches) |
| 100,000 | 75,016 | 70.7/91.2 ms | 55.452 s | 1,359 records/s | 12 h 32 min (752 batches) |

At 100,000, the Incident scan read 59,332 native rows in 119 chunks. The concurrent reservation held its transaction for 8.97 s, staged 256 KiB of IDs, and submitted 45,322 SQL statements. Peak historical PHP heap was 34 MiB. The native scheduler invocation including one batch took 0.34–0.36 s across the workloads. An immediate, interval-gated invocation took 0.20–0.22 s. The completion estimates allow one scheduled slot per batch and exclude external scheduler delays, disabled jobs and other queues.

#### Reset Numbering

| Seed | Scope | First / last preview | Confirmation and execution | Transaction | Native row lock wait | Mapping spool | Peak PHP heap |
|---:|---|---:|---:|---:|---:|---:|---:|
| 100 | Selected | 4.4 / 4.5 ms | 0.064 s | 0.063 s | 0.052 s | 0.03 MiB | 34.00 MiB |
| 100 | All | 14.2 / 14.4 ms | 0.101 s | 0.100 s | 0.080 s | 0.05 MiB | 34.00 MiB |
| 10,000 | Selected | 50.8 / 51.3 ms | 2.923 s | 2.922 s | 2.900 s | 1.81 MiB | 36.00 MiB |
| 10,000 | All | 92.1 / 90.9 ms | 4.584 s | 4.583 s | 4.518 s | 3.12 MiB | 38.00 MiB |
| 100,000 | Selected | 491.4 / 458.3 ms | 30.149 s | 30.145 s | 29.999 s | 18.18 MiB | 43.50 MiB |
| 100,000 | All | 896.4 / 845.8 ms | 45.030 s | 45.028 s | 44.746 s | 31.38 MiB | 60.50 MiB |

At 100,000, the scoped lock-to-spool stages took 1.03 s and 1.80 s, including revalidation and staging. The writers issued about 112,000 and 191,000 statements. MariaDB wrote about 120 and 104 MiB of redo respectively during each measured phase, including concurrent traffic. The completed fixture had 150,918 mapping rows (38.6 MiB allocated), 120,032 historical candidates (24.6 MiB allocated), 95,071 active references (36.3 MiB allocated) and 774 audit events before the HTTP access probe (0.36 MiB allocated). The largest fixture occupied about 1.1 GiB, including GLPI and synthetic snapshots. Peak sampled MariaDB RSS was about 315 MiB. The all-type rollback took 0.080, 1.315 and 4.443 s at the three sizes. The fault occurred after the reference deletion and 99 successful mapping inserts, so it includes rollback of the scoped reference deletion.

#### Live creation and native search

Native Ticket creation was measured with numbering disabled and enabled, then from one native worker during each numbering operation. Baselines have 16 requests per mode. Loaded phases have eight attempts each. Values are median / nearest-rank p95 / maximum in milliseconds. Baseline disabled and historical preview include first-request model warm-up. The p95 is the sample maximum at these sample sizes.

| Phase | 100 | 10,000 | 100,000 |
|---|---:|---:|---:|
| Numbering disabled | 11.1/124.4/124.4 | 10.0/129.4/129.4 | 10.9/131.4/131.4 |
| Numbering enabled | 12.5/16.2/16.2 | 12.0/15.5/15.5 | 11.7/16.9/16.9 |
| Historical preview | 13.1/110.5/110.5 | 12.0/108.3/108.3 | 11.6/114.3/114.3 |
| Historical reservation | 13.5/30.4/30.4 | 11.8/906.1/906.1 | 12.7/8,839.7/8,839.7 |
| Historical batch | 13.1/14.1/14.1 | 11.8/15.8/15.8 | 11.9/15.9/15.9 |
| Selected reset | 13.1/69.6/69.6 | 12.1/2,916.1/2,916.1 | 11.9/30,065.5/30,065.5 |
| All-type reset | 12.9/109.3/109.3 | 13.5/4,587.1/4,587.1 | 12.6/30,018.1/30,018.1 |

One live request reached the 30-second InnoDB lock timeout during the largest all-type reset. It left no partially committed native ticket. The retry after commit received its reference. The two waiting requests accumulated 44.75 s of row lock wait. The largest selected reset held one request for about 30 seconds and it completed. The verified workload checks detected zero deadlocks.

| Warm HTTP median, milliseconds | 100 | 10,000 | 100,000 |
|---|---:|---:|---:|
| Native ID sort, reference column absent | 53 | 59 | 110 |
| Native ID sort, reference column present | 54 | 132 | 1,497 |
| Mixed references ascending | 53 | 95 | 2,025 |
| Mixed references descending | 54 | 86 | 1,999 |
| Deep reference page with ID fallback | 56 | 85 | 2,139 |
| Reference filter and sort | 55 | 64 | 234 |
| Native ID filter and fallback | 55 | 53 | 56 |
| Operations | 39 | 47 | 88 |
| Audit Logs | 38 | 42 | 41 |
| Filtered Audit Logs | 37 | 42 | 43 |
| First / second reset mapping review | 59 / 56 | 145 / 145 | 850 / 843 |

The first 100,000-record reference sort following a dedicated database restart took 3.17 s, compared with a 1.97 s warm median on the same final data. InnoDB buffer restoration was disabled. The OS page cache was left in place. The measured deep page began at offset 64,990 and validated native ID fallbacks. The mixed-series boundary and exact ID filters preserved native ticket links.

#### Integrity, findings and operating limits

- **Integrity passed at all three sizes.** Database reconciliation checked native row snapshots, unique item and formatted references, sealed candidate ordinals, audited gaps, counters, preserved audit events and unaffected reference rows. Killing the private worker connection at the commit boundary preserved the starting cursor and reference data. Recovery completed the cohort and another run was idempotent. An injected reset write failure restored all protected tables and a fresh confirmation completed. The 100,000 HTTP review still required explicit acknowledgement and native password verification. A targeted interruption rerun and all ten standalone quick scripts also passed.
- **High for large online atomic resets.** The shared native range and sequence locks covered the entire transaction, including per-row writes. The 30.15 s and 45.03 s commits left insufficient margin for a 30-second request deadline. The observed lock timeout makes 100,000-class online resets unqualified. An owner decision is required on a supported bound or an execution design that preserves atomicity, uniqueness and audit guarantees. [Operating guidance](DEPLOYMENT.md#operating-large-numbering-changes)
- **Medium for historical confirmation latency.** Writing one candidate per statement under the native range and all sequence locks dominated the largest reservation. Batch processing retained short transactions. Use the scheduled rate for completion planning and a maintenance window for reservations of this size.
- **Medium for large native lists.** GLPI joined the item uniqueness index when the reference column was present. The generated reference sort used a temporary result and filesort across a broad native scan despite SQL pagination. Exact native ID lookups and the reference filter remained considerably faster on the tested data.
- **Low at the tested audit size.** Progress used the existing candidate status index for counts. The batch probe also used this index with a filesort for ordinal ordering, assessed after completing the jobs. The date-filter query used a primary-key scan with a timestamp function. Recheck plans with long-lived history before choosing any index change.
- **Release qualification remains open.** Application code, schema 2 and internal version `0.9.0-alpha.1` are retained. The fixture measured private loopback HTTP reads and in-process writers, with a two-client concurrency limit and a small audit history. Target PHP-FPM, gateway deadlines, higher concurrency, vendor security patch levels, final lifecycle and full browser qualification remain separate. Owner review precedes any subsequent work.


## M6-B-R1 reset safety limit

Use the same disposable socket-only GLPI 12.0.3 fixture layout as M6-B, with alpha.2 installed and active on an empty `cn_m6b_perf` database. Set the M6-B fixture environment and run `tests/fixtures/m6b/reset-limit.php` through the private PHP launcher. Then run `tests/fixtures/m6b/http-checks.py --port <loopback-port> --seed 10000 --stage reset-limit`. The PHP harness commits synthetic data and uses production writers after the verified-intent boundary. The HTTP harness uses the real GLPI route and fixture login.

| Test | Observed result |
|---|---|
| 9,499 eligible mappings | Both preview scopes accepted a mix of numbered and unnumbered records in a native population over 21,000. Deleted records and the native template stayed outside the cohort. The reclassified Request remained protected in the selected preview and counted in the all-type preview. |
| 9,500 eligible mappings | Both scopes previewed and committed 9,500 mappings. Mapping counts, ordering, unique references and counters reconciled in MariaDB. |
| 9,501 eligible mappings | An insertion after the all-type review and a reclassification after the selected review each caused rejection. Protected native and numbering tables matched their pre-attempt checksums, including references, counters, configurations, series, reservations and mappings. The shared plan rejects the first excess eligible row before staging its mapping. |
| Direct HTTP attempts | Selected and all-type submissions carrying client-supplied limit and count hints showed the limit and maintenance guidance without a confirmation token. Confirmation attempts with a previous token received HTTP 403. |
| Historical Numbering | Previewed and reserved 9,501 candidates and executed a full 100-record batch. |

At the 9,500-mapping boundary, one worker submitted eight native creations per reset. Both scopes committed and all live creations received references. The fixture recorded zero deadlocks and timeouts. The environment used Ubuntu PHP `8.5.4-0ubuntu1.8`, MariaDB `11.8.6-5ubuntu0.1`, two pinned vCPUs and a 30-second InnoDB lock wait limit.

| Scope | Execution | Transaction | InnoDB row-lock wait | Slowest live creation | PHP heap | Mapping spool |
|---|---:|---:|---:|---:|---:|---:|
| Selected | 4.83 s | 4.83 s | 4.78 s | 4.80 s | 32 MiB | 3.13 MiB |
| All four combined | 4.19 s | 4.19 s | 3.91 s | 4.20 s | 28 MiB | 2.71 MiB |

All 23 focused database checks and both direct HTTP rejection cases passed. Existing regressions passed on the same runtime with fresh synthetic data for each suite. These included 117 M4 reset and series HTTP checks, 25 native sorting checks, 78 M5 historical HTTP and worker checks, 33 M6-A-R1 reclassification checks, five account-validity checks and all ten quick scripts. The fresh installation reported alpha.2 enabled with schema 2 ready.

The 9,500 ceiling is a v1.0 operating restriction. Keep maintenance-window rehearsal on the actual deployment profile. Broader concurrency, vendor patch qualification, lifecycle, final browser and accessibility checks and owner acceptance remain release gates. Large-scale reset optimisation remains future work. Internal version `0.9.0-alpha.2` retains schema 2.

## M6-C compatibility qualification

**11 December 2026.** The owner accepted M6-B and M6-B-R1 as COMPLETE — QUALIFIED. GLPI 12.0.3 was the current stable upstream security release at verification. The release archive's SHA-256 matched the published asset digest. GLPI 12 lists PHP 8.3+, MariaDB 10.11+ and MySQL 8.0+. The 12.0.3 entry point checks PHP 8.3 through 8.6. This project exercised PHP 8.3.6 and 8.5.4. The packaged PHP requirements include the GLPI core XML and file extensions, mysqli, curl, GD, intl, mbstring, zlib, bcmath, Sodium ChaCha20-Poly1305 and OpenSSL, with working sessions and a 64-bit PHP runtime. The plugin uses GLPI's runtime and ships no additional Composer or npm runtime tree. [GLPI 12 requirements](https://www.glpi-project.org/en/glpi-12-release/) · [GLPI 12.0.3 entry point](https://github.com/glpi-project/glpi/blob/12.0.3/public/index.php) · [GLPI requirement checks](https://github.com/glpi-project/glpi/blob/12.0.3/src/Glpi/System/RequirementsManager.php) · [GLPI release and fixes](https://github.com/glpi-project/glpi/releases/tag/12.0.3) · [GLPI security advisories](https://github.com/glpi-project/glpi/security/advisories)

Fixtures were private, socket-only synthetic databases using an official GLPI archive and signed package repositories. The host exposed four vCPUs and 5.3 GiB RAM. Database tests used 128 MiB InnoDB buffers and a 30-second lock wait. The Apache/FPM fixture used a 256 MiB PHP memory limit and a 40-second request termination and proxy deadline. PostgreSQL, GLPI 10 and 11, and GLPI 13 are outside this plugin target.

| GLPI | PHP / serving mode | Database | Observed qualification |
|---|---|---|---|
| 12.0.3 | Ubuntu PHP 8.5.4-0ubuntu1.8, Apache 2.4.66-2ubuntu2.10 with PHP-FPM and CLI | Ubuntu MariaDB 11.8.6-5ubuntu0.1 | PASS — qualified with documented limitations. M4 HTTP 117 and native sort 25 passed. Native confirmation and reset rollback ran through Apache/FPM. This distributor build is distinct from the newer upstream maintenance build. |
| 12.0.3 | Ubuntu PHP 8.3.6-0ubuntu0.24.04.14, PHP fixture HTTP server and CLI | Ubuntu MariaDB 10.11.14-0ubuntu0.24.04.1 | PASS — qualified with documented limitations. M5 HTTP/worker 78 and account-validity 5 passed. This covers the minimum branches on a fixture web server. Current MariaDB 10.11 maintenance patch and production gateway qualification remain separate. |
| 12.0.3 | Ubuntu PHP 8.5.4-0ubuntu1.8, CLI | MariaDB 11.8.10-MariaDB-ubu2404 | PASS — qualified with documented limitations. Fresh schema 2, reset boundary, concurrent creation, transaction guards, case-insensitive collision, 18-digit precision, unattended scheduling and exhausted allocation passed. The row covers the CLI writer. |
| 12.0.3 | Ubuntu PHP 8.5.4-0ubuntu1.8, Apache 2.4.66-2ubuntu2.10 with PHP-FPM and CLI | Ubuntu MySQL 8.4.13.1-0ubuntu0.26.04.1 | PASS — qualified with documented limitations. Native fresh install, both reset scopes, transaction checks, injected reset rollback, historical failure recovery and account-validity passed in CLI. Native login, administration, historical preview and a confirmed selected reset passed over HTTP. MySQL 8.0, broader MySQL web coverage and release lifecycle are untested. |
| 12.0.3 | Official Docker image, PHP 8.5.13, native HTTP and CLI | Official MariaDB 11.8.10 | PASS — qualified on GitHub-hosted Ubuntu 24.04 x64. Plugin install, native referencing and security flows, scheduling and reset boundary passed. Docker with MySQL was untested. The published GLPI index digest was `sha256:365ab3517044621040e2975cfdea4ee92261d1f093cc0317ec606b03d10253a9`. [Official image metadata](https://github.com/glpi-project/docker-images/pkgs/container/glpi/versions?filters%5Bversion_type%5D=tagged) |

The tested Apache, PHP 8.5 and MySQL Ubuntu builds appear in the vendor's December security notices. The PHP 8.3.6 fixture uses the Noble backport listed in USN-9185-1. The current upstream MariaDB maintenance branches include 11.8.10 and 10.11.20. Recheck vendor patches before deployment. [Ubuntu Apache](https://ubuntu.com/security/notices/USN-9784-1) · [Ubuntu PHP 8.3](https://ubuntu.com/security/notices/USN-9185-1) · [Ubuntu PHP 8.5](https://ubuntu.com/security/notices/USN-9185-2) · [Ubuntu MySQL](https://ubuntu.com/security/notices/USN-9532-1) · [MariaDB maintenance and security updates](https://mariadb.org/mariadb-server-12-3-11-8-11-4-and-10-11-q4-2026-maintenance-releases/) · [PHP maintenance status](https://www.php.net/supported-versions.php)

MySQL exposed three narrow compatibility defects. Its parser rejected the MariaDB transaction-state variable. The corrected guard recognises an idle MySQL session with a private savepoint and refuses active read/write or read-only transactions and disabled autocommit. MySQL's `DEFAULT_GENERATED` flag accompanies the required automatic timestamp default, so the migration now accepts that exact flag while still rejecting update expressions. MySQL also reorders stored JSON object keys. The worker now compares series settings in a stable key order and retains strict type and value checks. A failed job kept cursor zero. The corrected worker resumed the same reservation, rolled back a killed connection and processed one batch. No DDL or schema version changed.

The focused 9,500-mapping reset took about 11.92 s selected and 11.55 s all-type on MySQL in this fixture. The slowest concurrent native creation took 12.47 s selected and 11.54 s all-type. Both scopes rejected 9,501 and preserved snapshots after stale confirmation. Historical preview admitted 9,501 candidates. Live contention remains deployment-dependent. Keep the 9,500 seal, maintenance-window guidance and native password requirements. [Operating guidance](DEPLOYMENT.md#operating-large-numbering-changes)

### Resumed combined-candidate checks

The disposable services had stopped and their private logs and databases survived. The exact working-tree plugin runtime was copied to the two private conventional fixtures and verified against the repository before targeted testing. The final candidate passed all ten quick scripts. The retained M4 and M5 runs supplied the HTTP security and permissions regression evidence. The accepted M6-A-R1 evidence supplies the 33 reclassification checks, with focused cross-type and stale reset assertions also passing in the M6-C MySQL boundary run.

- **MySQL web and integrity.** A native administrator could open Configuration, Operations, Audit Logs and Historical Numbering preview. Anonymous administration, cross-site confirmation and replay of a used intent were rejected. The native password challenge was bound to the reviewed operation. A selected Problem reset retained the native ID and wrote one old-to-new reference mapping, a new active series and a success audit with affected count one. An injected failure on the second mapping of a separate two-record reset restored native records, references, mappings, configurations, counters, series, reservations and audit checksums. The fresh preview produced the same seal. The schema readiness marker remained 2. Transaction guards, exact 18-digit formatting and case-insensitive collision checks passed on the combined candidate. Retained account-validity evidence covers expired administrators. Historical worker recovery preserved the reservation and resumed the same job from ordinal zero.
- **Firefox 162.0, Linux headless.** Both GLPI light and dark themes passed Configuration, Operations, Audit Logs, native reference sorting in both directions, pagination, and restoration of native IDs after removing the reference column through GLPI's display preferences. Historical and Reset Numbering previews and the native password confirmation flow passed. At 390 × 844 CSS pixels the reset review fit the admin panel and the acknowledgement and confirmation worked by keyboard. The early preference run encountered GLPI core's empty sort-options path when only the reference column was removable. With another valid optional column present, the native remove and refresh worked in both themes. The console also recorded Firefox headless diagnostics and an intermittent GLPI display-preference `sortable is not defined` error. Both final workflows completed. This is headless smoke coverage and leaves the full keyboard, accessibility and owner browser gates open.
- **Local Chromium 159.0.8154.59, Linux headless.** NOT TESTED for functional qualification. The earlier session closed during navigation. The resumed Chromium launcher reported `No usable sandbox!` before a functional browser session could start.
- **Local official Docker attempt.** NOT TESTED. The independent user-namespace probe failed with `unshare: write failed /proc/self/uid_map: Operation not permitted`. The public registry index digest in the matrix was rechecked without starting Docker. Use a dedicated disposable Linux VM or runner with a supported browser sandbox and its own Docker daemon, the pinned official image, fresh synthetic volumes, private network and fixture resource limits. Keep the shared daemon and existing deployments out of the test.

### GLPI metadata and release disposition

GLPI compares its normalized version with an inclusive minimum and an exclusive maximum. The previous `12.0.3` maximum excluded the target. The corrected declaration uses `min: 12.0.3` and `max: 12.0.4`. GLPI's native plugin check accepted the enabled candidate on 12.0.3. Nine boundary checks using the released GLPI implementation accepted stable 12.0.3 and rejected 11.0.9, 12.0.2, 12.0.4, 12.1.0 and 13.0.0. GLPI normalizes recognized prerelease flags and fourth numeric components, so it accepted 12.0.3-rc1 and 12.0.3.1 and rejected 12.0.4-rc1. The supported declaration is the tested stable release, GLPI 12.0.3. [GLPI prerequisite check](https://github.com/glpi-project/glpi/blob/12.0.3/src/Plugin.php#L2361-L2375) · [GLPI version normalization](https://github.com/glpi-project/glpi/blob/12.0.3/src/Glpi/Toolbox/VersionParser.php)

**Owner accepted M6-C as COMPLETE — QUALIFIED.** The tested stable target is GLPI 12.0.3. The internal candidate advances to `0.9.0-beta.1` with schema 2. Untested runtime and engine combinations stay outside the deployment claim. Lifecycle and final owner acceptance are tracked separately. Prefer the tested conventional Apache/PHP-FPM profile with current vendor security updates and rehearse on the production resource profile. Untested patch or gateway changes need deployment-specific checks.

Reproduce the native profile, reset and historical HTTP tests with guarded M4 and M5 fixtures. Reuse `tests/fixtures/m6b/reset-limit.php` on disposable MariaDB. The MySQL run used controlled synthetic sequence tables and a private launcher. Run `php tests/fixtures/m6c/version-boundaries.php <extracted-glpi-12.0.3>` to exercise the version declaration. The reusable `tests/fixtures/m6c/db-session.php` verifies the transaction and namespace guards with `GLPI_CUSTOMNUMBERING_M6C=ALLOW_DISPOSABLE_COMPATIBILITY` and `GLPI_CUSTOMNUMBERING_M6C_ROOT` set to the installed disposable GLPI root. Keep command outputs, exact build digests and browser logs private outside the repository.

### M6-C-R4 dedicated GitHub verification

The [publication handoff](M6_C_R4_PUBLICATION.md) documents the exact candidate inventory and the owner-controlled branch trigger. The job uses the official GLPI 12.0.3 and MariaDB 11.8.10 linux/amd64 manifests with recorded digests. It installs the committed plugin archive through the GLPI console, exercises the native HTTP authorization and numbering flows, invokes Historical Numbering through the native CLI entry point, and reconciles the disposable database. The reset test previews exactly 9,500 records in each scope, rejects 9,501 combined in the shared plan, and checks selected and combined HTTP rejection at 9,501 or more, including protected-table snapshots. There is no release-scale benchmark in the workflow.

Google Chrome from the Ubuntu 24.04 runner supplies the Chromium browser. The test asserts the browser's own Linux sandbox verdict and Seccomp-BPF status before checking light and dark administration, native search, preview, keyboard confirmation and accessible names for the reset fields. A separate Firefox pass observes the same display-preference operation with the plugin enabled and performs a native column removal with the plugin disabled.

The preserved Firefox log attributes the intermittent `sortable is not defined` exception to JavaScript rendered by GLPI's native `displaypreference.form.php`. The GLPI display-preference template calls the `sortable` global during initialization. Custom Numbering does not register or implement that global. The prior trace identifies the source of the exception, while the paired run checks whether the loading failure reproduces without the plugin. Local Firefox 162.0 runs passed reference-column removal with the plugin enabled and persisted a native personal-column removal with the plugin disabled. The intermittent exception did not recur in those checks. Its native call site is established, while the conditions that trigger the error remain unconfirmed. The hosted comparison retains only counts and outcomes. [GLPI display-preference initialization](https://github.com/glpi-project/glpi/blob/12.0.3/templates/components/search/displaypreference_config.html.twig#L133-L145)

Local preparation passed actionlint, ShellCheck, PHP and Python syntax checks and all ten standalone quick checks. The new state and HTTP assertions passed with the guard adapted to fresh socket-only MariaDB 11.8.10 fixtures and GLPI 12.0.3 on PHP 8.5.4. They covered native allocation and display for all four types, operation-bound password confirmation, CLI processing, the exact 9,500 boundary in both scopes, oversized HTTP rejection and protected-table reconciliation.

[Hosted run 48825910037](https://github.com/hexmorth-studios/glpi-customnumbering/actions/runs/48825910037) exercised commit `15a6628a9e61285f40924713f519816b0f9e9f75` on Ubuntu 24.04 x64 with Docker 28.0.4. Official GLPI 12.0.3 with PHP 8.5.13 and MariaDB 11.8.10 passed. Chrome and ChromeDriver 158.0.8127.88 passed with Seccomp-BPF enabled in light and dark themes. Firefox 161.0 passed the plugin-enabled comparison. The overall job failed at the plugin-disabled native Firefox comparison. Both comparison phases reported zero instances of the prior `sortable is not defined` error. The owner accepted the results with this qualification and deferred investigation of the native-only comparison.

## M6-D essential lifecycle qualification

**11 December 2026.** Two fresh, disposable GLPI 12.0.3 installations used Ubuntu PHP 8.5.4 and socket-only MariaDB 11.8.10. The installed candidate was `0.9.0-beta.1` at schema 2. The published `v0.1.1-beta.1` archive matched its released `SHA256SUMS` entry, `f82217289dd01d61edbb3c521c6f698e7d1518fbbbb5084a71f24d4c6292f15b`. [Published beta assets](https://github.com/hexmorth-studios/glpi-customnumbering/releases/tag/v0.1.1-beta.1)

| Check | Observed result |
|---|---|
| Fresh installation | Native install and activation produced ready schema 2, four disabled New Records Only configurations with six digits and counters at 1, and the 60-second CLI Historical Numbering action. After enabling numbering, native creation allocated the first Incident, Request, Change and Problem references. |
| Published beta upgrade | The published archive ran on GLPI 12.0.3 and issued four references with non-default prefixes, width, starting counter and minimum native ID. Native installation and activation of the candidate migrated to schema 2. Snapshots preserved native records and their IDs, references and timestamps, configuration fields and counters exactly. Legacy references resolve through their inaugural series. The candidate assigned sequence 38 to one new record of each type. |
| Deactivate and reactivate | Snapshots matched across all ten plugin-owned tables and the native Ticket, Change and Problem tables. |
| Uninstall and reinstall | Native uninstall and reinstall preserved the same table snapshots. The reinstalled plugin was active at schema 2, registered the CLI automatic action, and continued all four sequences at 39. |
| Recovery and quick checks | Reused the accepted [M2 interrupted legacy migration and successful retry](#m2-migration-fixture) evidence. Ran the existing quick suite once. All ten standalone scripts, PHP syntax and the committed archive inventory check passed. |

Both plugin versions ran on GLPI 12.0.3. The internal beta.1 required GLPI 12.0.3. [Current candidate installation and upgrade](DEPLOYMENT.md#install-or-upgrade-the-090-rc3-candidate)

No release-blocking defect surfaced in the essential lifecycle checks. The owner accepted M6-D as COMPLETE — QUALIFIED on 11 December 2026 and authorised combined M6-E/F. Final owner smoke testing and stable publication remain separate decisions.

## M6-E/F packaged release candidate

**11 December 2026.** The owner accepted all 18 visual and functional checks on the dedicated GLPI 12.0.2 deployment of 0.9.0-beta.1 with its test-only compatibility allowance.

- The owner database backup restored to a separate database and produced a byte-identical logical export. Native GLPI upgrade and packaged plugin installation completed on GLPI 12.0.3 with official Docker PHP 8.5.13 and MariaDB 11.8.9. Custom Numbering 0.9.0-rc.1 was enabled at schema 2, and protected table checksums matched before and after. The 25 issued references, four configurations, 21 reset mappings and 142 audit events remained intact.
- The actual release candidate archive contained 46 allowlisted files under `customnumbering/`. Extraction, file modes, GPL notices, SHA-256 and the deployed file inventory passed. The runtime diff from the accepted beta consisted of the version constant.
- On the disposable restore, Configuration, Operations and Audit Logs rendered. Native Change creation allocated the expected next reference. Native password confirmation reserved a Historical Numbering job. The 60-second CLI action completed it and assigned the target reference. Anonymous access, cross-site confirmation and replay were rejected. The 9,500 reset ceiling was confirmed from the unchanged runtime and accepted boundary evidence.
- `bash scripts/test-quick.sh` passed once with PHP 8.5.4, linting 77 files and running all ten quick scripts. Its Git archive matched the allowlist. The previously accepted compatibility, scalability, security and lifecycle suites were carried forward. The native-only Firefox comparison failed and remains deferred.

The owner subsequently completed final smoke testing. [Stable publication and Marketplace preparation](WORKFLOW.md#proposed-stable-v100-publication)

## GLPI 12 compatibility policy revision

The declared range for 0.9.0-rc.2 is `>= 12.0.0` and `< 13.0.0`. The native boundary check accepted representative GLPI 12 values and rejected GLPI 11 and 13. GLPI normalizes recognized prerelease suffixes when applying this gate. Use the latest security-patched GLPI 12 release. The declaration also covers GLPI 12 releases beyond the observed matrix.

| GLPI | Candidate and scope | Observed result |
|---|---|---|
| 12.0.0, 12.0.1 | rc.2 on isolated official Docker images, PHP 8.5.12 and MariaDB 11.8.9 | Native install and activation reached schema 2. All three admin views rendered, native Change allocation and reference search worked, and native password confirmation bound the review to a one-record historical job that the CLI action completed. |
| 12.0.2 | rc.2 on the disposable P7 copy, PHP 8.5.12 and MariaDB 11.8.9 | Verified the pre-upgrade restore, native beta-schema migration and activation. Original records, references, configurations and counters matched before live allocation. The next synthetic Request received the expected reference, and only its own counter advanced. |
| 12.0.3 | Accepted rc.1 and earlier evidence | The existing qualification and its limits carry forward for unchanged paths. The rc.2 legacy URL branch only applies before 12.0.1. The native-only Firefox comparison failed and remains deferred. [Compatibility matrix](#m6-c-compatibility-qualification) · [Packaged rc.1](#m6-ef-packaged-release-candidate) |

GLPI 12.0.0 stores the reauthentication replay target as an absolute URL. The initial focused test reached the native prompt without the plugin's operation challenge. The correction accepts the legacy URL only if it exactly matches the expected operation path on the active request's origin. The POST method, actor, intent, permissions and native password checks still apply. GLPI 12.0.1 and later use the existing root-relative comparison. [GLPI 12.0.0 source](https://github.com/glpi-project/glpi/blob/12.0.0/src/Glpi/Security/ReAuth/ReAuthManager.php) · [GLPI 12.0.1 source](https://github.com/glpi-project/glpi/blob/12.0.1/src/Glpi/Security/ReAuth/ReAuthManager.php)

## CN-BUG-003 existing-session profile refresh

The owner confirmed that a fresh login restored Operations, Audit Logs, Reset Numbering and Start New Series on the rc.2 P7 copy. The beta upgrade registered the correct grants while leaving the active session's cached profile rights stale.

- GLPI 12.0.0 through 12.0.3 reload the current profile when its stored `last_rights_update` advances. rc.3 updates that native value within the registration transaction only for profiles receiving missing rights. The focused timestamp regression also passed when the prior timestamp was ahead of the request clock. A repeat registration preserved timestamps, explicit denials and existing grants.
- On a disposable GLPI 12.0.2 beta restore, the same administrator session gained the three tabs and both series actions on its next request. Both a numbered Request series and the empty Problem series passed. The existing configuration-only session could open Configuration. GLPI returned HTTP 403 for its direct Operations, Audit Logs and series requests.
- Native password confirmation completed a synthetic Start New Series operation. Unauthorized, cross-site and replayed confirmations were rejected. The unchanged legacy URL strategy passed focused same-origin, wrong-origin, wrong-route and mismatched-intent checks. The previously accepted GLPI 12.0.0 native password flow remains applicable.
- The beta migration preserved native records, references, counters and configurations. The P7 rc.2-to-rc.3 update retained all 12 tickets, two changes, six references, four configurations and four counters. The P7 database remained at GLPI 12.0.2 and plugin schema 2. The verified rollback dump restored byte-for-byte. Only the plugin registry and GLPI event log changed during the update.
- The quick suite ran once. All 77 existing PHP files passed syntax, all ten scripts passed, and the archive inventory passed. The new focused registration test passed separately after syntax validation.

Run `tests/AdminAccessRegistrationIntegrationTest.php` only in the guarded disposable CN-BUG-003 beta-upgrade copy after activating rc.3. The test creates a synthetic probe profile. Publication was on hold at this stage.

The owner passed all five rc.3 checks on GLPI 12.0.2 and closed CN-BUG-003.

## Customer core upgrade

**12 December 2026.** Focused verification passed on the dedicated customer copy with PHP 8.5.12 (CLI), MariaDB 11.8.9-MariaDB-ubu2404 and Custom Numbering 0.9.0-rc.3. The owner accepted the customer upgrade as COMPLETE — QUALIFIED after all five final checks passed. The owner also confirmed that the editable Problem series draft preview disappears when the first reference locks the series.

- With the application stopped after owner inspection, the database restored and produced a byte-identical dump. Separate restores verified application code and persistent data, including file ownership and modes.
- Under maintenance, the verified GLPI 12.0.3 distribution replaced the 12.0.2 core while the installed plugin directory stayed in place. GLPI suspended execution during the version mismatch. The native `php bin/console db:update -n` checked schema integrity and automatically resumed active plugins. The registry stayed enabled. All 46 installed plugin SHA-256 hashes matched before and after restart. No plugin install, activation or migration was needed.
- Before new records, the native ticket, change and problem tables, 829 profile-right rows and all ten plugin tables matched the original protected dump byte for byte. This covered 12 tickets, two changes, six references, four configurations, four counters, four series and one audit entry. Only core configuration, events and logs differed across 457 table checksums. Schema 2 remained ready and Historical Numbering retained its 60-second CLI registration.
- The restarted customer copy served the login page. One synthetic incident received the predicted eighth incident reference. Only the incident counter advanced, to nine.
- A network-isolated copy of the upgraded application and database passed authenticated HTTP checks with a synthetic administrator. Configuration, Operations, Audit Logs, Reset Numbering and Start New Series opened for Request and Problem. GLPI accepted the native password challenge and returned the matching confirmation form. The check stopped before submitting the series change.
- Retain the paired backup until acceptance. Check both plugin status and execution mode before resuming intake. If execution remains suspended, investigate before creating records. Prior security, compatibility and regression qualifications remain in effect.

## Automation design

1. Quick runner: explicit allowlist, lint all tracked PHP, process timeout and nonzero exit propagation; no integration scripts or workers executed. Run only inside an approved isolated environment. Track script results, not inferred assertion counts.
2. Integration runner (not implemented): independent fresh fixtures for rollback allocator, eligibility/tab, committed store+post-assignment pair, runtime checks and separate worker scenarios. Validate DB identity, network, mounts, image digest, exact fixture prerequisites before running. Fail closed; no reuse of existing volumes. Capture observed row snapshots, worker synchronization outcomes and exit codes; clean only resources owned by the run after evidence retention.
3. Lifecycle and release suite (not implemented): native install/activation/deactivation/uninstall/reinstall and upgrade, integrity, browser smoke, packaging and explicit version matrix. Do not equate quick CI with release readiness.

[Quick checks CI](../../.github/workflows/quick-checks.yml) uses a GitHub-hosted runner, read-only contents permission, and checkout without credential persistence. It runs the standalone suite for pull requests and pushes to the integration and release branches. Record the observed check status. Changes to required checks or branch protection require separate owner authorisation.


## M4 isolated write verification

Run the M3 owner-retest regression and M4 HTTP harness against a disposable copy of the M3 database in the existing isolated fixture. The M4 copy uses the database name `glpi_customnumbering_scratch_m4_copy`, private GLPI config, session and log directories, a staged runtime at `/tmp/cn-m4-copy`, and multiple PHP development-server workers on the internal fixture network. Install and activate the staged plugin in the copy before testing. Run `python3 tests/fixtures/m4/http-checks.py --glpi-image <approved-local-image> <private-fixture-password-file>`. The harness verifies the fixture identity and the state worker refuses the owner's database.

The harness compares committed configuration, series, counters, references, native IDs, operation reservations, and audit events. It observes database lock waits to synchronise administrative and allocation requests. Injected errors apply only on the disposable copy. Chromium checks both native themes, narrow and desktop layouts, keyboard and axe coverage, and the native password flow. See [M4 acceptance](UI_ACCEPTANCE.md#m4--reset-numbering-and-start-new-series).
