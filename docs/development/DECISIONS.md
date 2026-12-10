# v1.0 decision register

The owner approved these product decisions. The [task register](TASKS.md) records implementation authorisation separately.

| Decision | Approved policy | Consequence |
|---|---|---|
| v1.0 scope freeze | Configuration, Operations, and Audit Logs. Prioritise function, visual implementation, data integrity, published beta upgrade compatibility, and Marketplace readiness. | Authorise each milestone separately. |
| Numbering modes | Include existing, New records only, and Advanced minimum native GLPI ID for each of the four supported types. | Keep custom starts independent of native IDs. Preserve the beta threshold on upgrade. |
| Live allocation during backfill | Continue live numbering above the reserved historical range. | Retain reserved numbers after skips or cancellation and audit any gaps. |
| M5 operation control | Disabling numbering pauses historical work. Re-enabling permits an authorised administrator to resume the existing operation. | The approving profile must retain its live grant. Cancellation preserves assigned references and permanently closes unused reservations as audited gaps. |
| Migrated beta backfill | Allow one explicitly confirmed historical job within the existing series and threshold. | Preserve the locked settings and recover through the confirmed job. |
| Configuration locking | Keep the active series editable until its first reference is issued or reserved. Keep enablement independent. | A preview leaves setup editable. Protected changes after locking use Reset Numbering or Start New Series. |
| M4-R1 scope amendment | The owner authorises Reset Numbering to reassign references for the selected type or all four types in Include existing mode. This is the sole exception to issued-reference immutability. Start New Series passed initial owner testing and continues to require a distinct prefix and preserve issued references. | Keep native IDs, unaffected references and protected reservations intact. Keep prior series and traceable old-to-new mappings. Require atomic completion, a reason, explicit confirmation and fresh native password verification. |
| Strong authentication | Retain verified GLPI-native password confirmation for v1.0. Defer all additional confirmation methods to future versions. | Preserve native permissions and CSRF protection, and gate unsupported methods. |
| Audit retention | Retain indefinitely by default, subject to documented organisational retention and privacy obligations. Preserve history through upgrade and uninstall/reinstall. | Routine editing and deletion are unavailable. Configurable retention and CSV export are deferred. |
| Upgrade and recovery | Use non-destructive migrations and rehearse migration-aware deployment and recovery before development schema deployment. | The code-only deployment runner cannot restore database state. |
| Verification | Preserve existing regression coverage. Test 100, 10,000, and 100,000 records, with an optional 1,000,000-record run if resources permit. | Record automated evidence and provide owner browser checks for applicable milestones. |
| Mandatory visual deliverable | Implement the owner-approved mock-up within native GLPI components, themes, and security constraints. | Follow the [visual specification](../product/UI_DESIGN.md) and [acceptance checklist](UI_ACCEPTANCE.md). GLPI owns the step-up prompt. Example values in the concept are illustrative. |

Keep operational approvals and evidence in [TASKS.md](TASKS.md). Record later changes here with the owner decision, affected requirements, and verification impact.
