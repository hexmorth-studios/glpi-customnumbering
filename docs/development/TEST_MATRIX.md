# Test inventory — DWI-04A (draft)

Test inventory source: b8e342e669c6b6931efda3321fbf4703dd9cec8b. Integration target baseline: 3e11cd57718cc195cdc872f2027b13a097685000 (documentation-only changes since inventory). Static review, not evidence of execution. All integration work requires newly provisioned disposable GLPI 12.0.2 / MariaDB 11.8 resources; never attach historical or production databases, volumes or shared Docker sockets. PHP runtime must be recorded, not treated as a GLPI compatibility claim.

| Script (under tests/, .php) | Tier | Prerequisites / effects |
|---|---|---|
| ConfigurationConflictPolicyTest | Quick | standalone |
| ConfigurationLockPolicyTest | Quick | standalone |
| ConfigurationPageTest | Quick | standalone with temporary GLPI stubs |
| ConfigurationValidatorTest | Quick | standalone |
| CounterPolicyTest | Quick | standalone |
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

## Automation design

1. Quick runner: explicit allowlist, lint all tracked PHP, process timeout and nonzero exit propagation; no integration scripts or workers executed. Run only inside an approved isolated environment. Track script results, not inferred assertion counts.
2. Integration runner (not implemented): independent fresh fixtures for rollback allocator, eligibility/tab, committed store+post-assignment pair, runtime checks and separate worker scenarios. Validate DB identity, network, mounts, image digest, exact fixture prerequisites before running. Fail closed; no reuse of existing volumes. Capture observed row snapshots, worker synchronization outcomes and exit codes; clean only resources owned by the run after evidence retention.
3. Lifecycle and release suite (not implemented): native install/activation/deactivation/uninstall/reinstall and upgrade, integrity, browser smoke, packaging and explicit version matrix. Do not equate quick CI with release readiness.

CI candidate uses GitHub-hosted runner, pull_request (not pull_request_target), contents: read, checkout without credential persistence, no secrets or deployment. Checkout v7.0.1 pinned to verified commit 3d3c42e5aac5ba805825da76410c181273ba90b1; record actual runner PHP, exercise success and intentional failure on a controlled task branch, then require the actual observed check name via ruleset update after owner authorization. Do not use path filters that could leave required checks pending. No changes to main or release tags in DWI.
