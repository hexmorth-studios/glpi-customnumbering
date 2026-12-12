# Custom Numbering v1.0 architecture

This is the approved target design. The beta uses one configuration and one next-number counter per record type. Its allocator runs on GLPI item creation and stores a globally unique reference for each native item. Incident and Request share the native Ticket identity. Existing record search and display integrations continue to resolve that identity. [Beta schema](../../hook.php) · [Allocator](../../src/ReferenceAllocator.php)

## Storage and allocation

| Data | v1.0 design |
|---|---|
| Active configuration and counter | Keep the per-type rows authoritative for writes. Add the active series link, mode, and configuration revision. |
| Series | Record each series definition and preserve the final counter at retirement. An active series becomes locked at its first issue or reservation. |
| References | Retain both uniqueness constraints, on native item identity and on the formatted reference. Add nullable series attribution. Resolve unmodified beta rows to their inaugural series by record type. |
| Operations and candidates | Store the sealed selection, actor, series and revision, reservation, candidate ordinal, and durable progress. Allow at most one confirmed job per type at a time. |
| Column labels | Import the beta’s three GLPI configuration values into plugin-owned settings. Write labels and their audit events in the same transaction. |
| Audit | Store append-only events with stable operation identifiers. See the [security and audit model](SECURITY_MODEL.md). |

Use the same transaction discipline for live allocation, configuration changes, rotation, reservation, and historical assignment. Lock per-type sequence rows before configuration rows. Serialize cross-type namespace changes before taking per-type locks. Where a writer needs native record locks, coordinate their order with GLPI’s creation path. Keep batches short and use GLPI savepoints when the creation hook runs inside an outer transaction.

Both administrative actions share the namespace lock, series replacement, formatting and audit infrastructure. Start New Series locks all sequence rows, retires its selected series, and preserves issued references and the retired next counter. Its distinct-prefix policy continues to protect active and retired series.

### Atomic Reset Numbering

Review independently orders each affected type by native ID using the same keyset scanning and eligibility rules as the planned historical workflow. It seals configuration, counters, eligible record identities, prior references and ordered replacements into a session-bound digest. Preview pages show up to 100 mappings. Execution builds the same plan again and uses a private temporary stream to stage the complete mapping while keeping only one scan batch and the reviewed reference IDs in memory.

The writer takes the namespace lock, opens a repeatable-read transaction and locks native primary-index ranges before the sequence and configuration rows. The lock order accommodates the GLPI creation hook's native transaction. The primary-index range locks prevent insertion and eligibility phantoms until commit. Incident and Request share the Ticket table and can temporarily wait on the same lock. A new native record committed before the fence makes the previous preview stale. An insert queued behind the fence can allocate from the replacement after commit.

Compare the complete formatted interval under the reference column's unique-index collation. Exempt only prior values being replaced from affected types. Recheck collisions against unaffected references, unaffected series history, confirmed reservation ranges, and the other proposals. Retire the selected series, preserve its final counter, and switch to Include existing and enabled. Remove only the reviewed plugin reference rows inside the transaction, then write the complete replacement set under the existing native-item and formatted-reference unique indexes. This allows swaps without intermediate duplicate values or committed gaps. Retain prior reference text, sequence, timestamps and attribution in version 2 reset mapping storage keyed by the success audit event.

Every selected type and mapping commits together. A failure or interrupted database connection rolls back the entire transaction. Start over with a fresh review after a rollback or confirm the recorded success in Audit Logs if the browser did not receive the response. Years and schedules do not drive the reset. The separate Historical Numbering workflow below shares the native scan and namespace checks.

## Historical workflow

1. Scan in ascending native ID up to a captured upper ID using keyset pagination and bounded chunks. Seal and persist the candidate identities and ordinals before presenting counts, capacity, and the proposed range. Exclude deleted records and templates and check existing references by native identity. Previewing changes neither the counter nor references.
2. After confirmation and strong step-up, recheck permissions, series, revision, current counter, and capacity under lock. A stale range needs a fresh preview. Reserve one contiguous range and move the live counter beyond it in the same commit. Reject a reservation that would leave no room for live allocation.
3. Use a GLPI automatic action to process one bounded batch at a time, starting at 100 candidates. Recheck the native type and eligibility and look for an existing reference. A transaction commits the assignments, progress, and audit event together. Retries use the same operation and ordinal, including after a worker interruption. Preserve approved and assigned numbers when candidates are skipped or cancelled.
4. Disabling numbering pauses the job. Resume through the saved reservation and cursor after authorisation. A confirmed job consumes the one-off migrated beta approval. A failed batch can be retried within that same job.

The web preview captures the upper native ID, eligibility counts and an ordered-candidate digest without writing database rows. Confirmation locks the native range through the cutoff, then the sequence and configuration rows, and revalidates the digest. A reservation stores the approving profile and protected series settings in the existing operation selection JSON. Worker processing locks up to 100 native candidate identities before the per-type sequence and operation. Candidate outcomes, references, cursor and audit commit together. Database interruption leaves the prior committed cursor available for retry. An explicit batch error records a Failed state after rollback when storage is reachable.

The native HistoricalNumbering automatic action runs one batch per invocation. Cancellation records remaining candidates as skipped with the cancellation code and preserves their reservation. Its committed ordinal records the number actually processed before cancellation. After disabling and re-enabling, an authorised administrator explicitly resumes the same operation. Older fixture operation rows remain in read-only history.

See the [GLPI automatic action API](https://glpi-developer-documentation.readthedocs.io/en/latest/plugins/crontasks.html).

## Upgrade design

Use additive, versioned, resumable migrations. Import each beta type as an inaugural series in Advanced minimum native GLPI ID mode. Preserve its original configuration, threshold, enablement, counter including exhaustion, references, labels, and timestamps. Preserve native IDs, issued references, and audit history through upgrades and uninstall/reinstall. Verify schema readiness before enabling new writers.

Index job progress, series lookups, and audit filters. Review query plans before adding indexes to large reference tables. Rehearse interruption and partial migration recovery because MariaDB DDL can commit independently of the surrounding transaction. The [deployment procedure](DEPLOYMENT.md) defines the recovery boundary and the schema deployment gate. [MariaDB implicit commits](https://mariadb.com/docs/server/reference/sql-statements/transactions/sql-statements-that-cause-an-implicit-commit)

### M2 schema and read contracts

Schema version 1 adds a journal, series, settings, operations, candidates, and audit tables. It adds the active series pointer, mode and revision to configuration. It adds nullable attribution and a series/type lookup index to references without rewriting beta rows. A migrated type resolves legacy reference rows through its inaugural series. Its original advanced minimum ID applies and its one-off legacy approval is recorded. A fresh type starts disabled in New records only mode. Existing live writers maintain series definition and explicit attribution transactionally. The configuration store accepts mode edits before issue or reservation and increments the configuration revision when settings change. The existing column-label form uses plugin-owned settings and commits audited label changes together.

The series reader returns exact decimal strings for the counter and counts. Exhaustion suppresses the unallocatable next number and reference. The reader distinguishes actual issued rows, pending confirmed candidates, and recorded skips. Gaps with no known cause are reported as unclassified consumption. Missing or inconsistent series data yields an unavailable result. The storage-only operation and audit readers expose stable IDs and committed progress, with deterministic audit pagination. M4-R1 adds the reset-mapping table in schema version 2 without rewriting existing data at migration. M5 uses these schema version 2 tables without DDL.
