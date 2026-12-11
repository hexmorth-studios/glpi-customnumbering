# Custom Numbering v1.0 roadmap

The roadmap orders the [approved requirements](../product/REQUIREMENTS.md) into independently verifiable milestones. The [task register](TASKS.md) records authority to act. Each implementation milestone closes with automated test evidence and manual browser instructions where applicable.

The v1.0 scope is frozen around Configuration, Operations, and Audit Logs. Implement the approved visual mock-up within native GLPI constraints. Prioritise functioning workflows, visual implementation, data integrity, published beta upgrade compatibility, and Marketplace readiness. Further authentication methods are deferred.

## M0 — CN-BUG-002 and documentation foundation

Integrate the verified form-retention fix and establish the permanent documentation and [agent scope update](../../AGENTS.md). Review the code and documentation as separate commits. Record the owner’s browser evidence and the automated results before integration.

## M0-UI — Visual design foundation

Preserve the owner-approved concept and establish the [visual specification](../product/UI_DESIGN.md) and [acceptance checklist](UI_ACCEPTANCE.md). This is a documentation task. The checklist allocates UI verification to the existing technical milestones.

## Technical milestones

| Milestone | Dependencies and acceptance evidence |
|---|---|
| **M1 — Security and compatibility proof** | Start after M0 integration and authorisation. Prove native permissions and strong step-up on the supported GLPI build. Verify native tabs, component fit, and accessibility limitations. Automate rejection of fallback, bypass, replay, expired intents, and revoked rights. Verify GLPI-native password confirmation in the owner browser and fail-closed behaviour for unsupported methods. |
| **M2 — Schema and upgrade** | Rehearse fresh install, published beta upgrade, interrupted migration, recovery, and uninstall/reinstall on disposable fixtures. Compare preserved native IDs, references, counters, labels, and audit history. Rehearse the migration-aware deployment procedure before a development schema deployment. |
| **M3 — Configuration, audit, and UI** | Use the M1 security proof and M2 storage. Deliver all three modes, the record-type selector, verified series statistics, transactional audit, and native Configuration, Operations, and Audit Logs tabs. Verify activation, lock boundaries, retained form values, permission checks, audit filtering, reference display, and both themes. |
| **M4 / M4-R1 — Reset Numbering and Start New Series** | Preserve the owner-tested Start New Series action. Deliver the revised one-type and all-type Reset Numbering with a sealed mapping preview, fresh native password confirmation, atomic reassignment, retained series history and audit mappings. Verify migration and concurrent creation before deployment to the isolated M3 fixture. |
| **M5 — Historical preview and execution** | Verify previews before enabling jobs. Test all four types, live allocation during reservation, the migrated beta exception, restart, retry, and cancellation. Demonstrate multiple bounded batches and provide browser steps for preview, confirmation, progress, and audit. Run release-scale workloads under M6. |
| **M6 — Release verification** | M6-A reviews production code and prepares the internal alpha under the [versioning policy](DECISIONS.md). The owner accepted M6-A and M6-A-R1 as PASS — QUALIFIED. [M6-B performance verification](TEST_MATRIX.md#m6-b-performance-and-scalability-verification) establishes workload and operating limits. The owner accepted M6-B and M6-B-R1 as COMPLETE — QUALIFIED. M6-C records exact [compatibility results](TEST_MATRIX.md#m6-c-compatibility-qualification). Chromium and official Docker qualification remain open. The candidate stays on alpha.2 pending compatibility acceptance. Verify fresh installation, upgrade and lifecycle under M6-D. Complete release regression and owner browser acceptance under the separately authorised gates. Verify the implemented mock-up and Marketplace readiness. Record tested GLPI and MariaDB versions and remaining gaps. Release requires separate owner approval. |

## Future scalability

Evaluate larger atomic resets using measured lock duration and write costs. Raising the v1.0 ceiling or changing the reset execution model requires a separate design and owner authorisation.

## Interface backlog

| Item | Milestone | Acceptance |
|---|---|---|
| CN-IMP-001 — Exhausted sequence preview | M3 | Show exhaustion separately from invalid input and unavailable counter data. Verify the existing enable and disable behaviour for exhausted sequences. |
| CN-UI-001 — Heading and status badge spacing | M3 | Verify consistent spacing in the native layout at supported viewport sizes. |
| CN-UI-002 — Status badge text contrast | M3 | Verify readable status text using native styles in light and dark themes. |
| Consistent reference display | M3 | Check Incident, Request, Change, and Problem lists and detail headings, including native links, search behaviour, and records without a custom reference. |
| Native GLPI light and dark theme compatibility | M3 and M6 | Verify tabs, validation messages, indicators, confirmations, and audit views in both themes. |
