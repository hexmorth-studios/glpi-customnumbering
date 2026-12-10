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

### M6 historical workload targets

Run **100**, **10,000**, and **100,000** records. Run the optional **1,000,000-record stress test** only if resources permit. Record throughput, batch duration, peak memory, lock waits, and live allocation latency. Check reference and counter correctness at each tested size with concurrent live creation.

## Automation design

1. Quick runner: explicit allowlist, lint all tracked PHP, process timeout and nonzero exit propagation; no integration scripts or workers executed. Run only inside an approved isolated environment. Track script results, not inferred assertion counts.
2. Integration runner (not implemented): independent fresh fixtures for rollback allocator, eligibility/tab, committed store+post-assignment pair, runtime checks and separate worker scenarios. Validate DB identity, network, mounts, image digest, exact fixture prerequisites before running. Fail closed; no reuse of existing volumes. Capture observed row snapshots, worker synchronization outcomes and exit codes; clean only resources owned by the run after evidence retention.
3. Lifecycle and release suite (not implemented): native install/activation/deactivation/uninstall/reinstall and upgrade, integrity, browser smoke, packaging and explicit version matrix. Do not equate quick CI with release readiness.

[Quick checks CI](../../.github/workflows/quick-checks.yml) uses a GitHub-hosted runner, read-only contents permission, and checkout without credential persistence. It runs the standalone suite for pull requests and pushes to the integration and release branches. Record the observed check status. Changes to required checks or branch protection require separate owner authorisation.


## M4 isolated write verification

Run the M3 owner-retest regression and M4 HTTP harness against a disposable copy of the M3 database in the existing isolated fixture. The M4 copy uses the database name `glpi_customnumbering_scratch_m4_copy`, private GLPI config, session and log directories, a staged runtime at `/tmp/cn-m4-copy`, and multiple PHP development-server workers on the internal fixture network. Install and activate the staged plugin in the copy before testing. Run `python3 tests/fixtures/m4/http-checks.py --glpi-image <approved-local-image> <private-fixture-password-file>`. The harness verifies the fixture identity and the state worker refuses the owner's database.

The harness compares committed configuration, series, counters, references, native IDs, operation reservations, and audit events. It observes database lock waits to synchronise administrative and allocation requests. Injected errors apply only on the disposable copy. Chromium checks both native themes, narrow and desktop layouts, keyboard and axe coverage, and the native password flow. See [M4 acceptance](UI_ACCEPTANCE.md#m4--reset-numbering-and-start-new-series).
