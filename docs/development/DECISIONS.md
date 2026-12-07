# v1.0 decision register

The owner approved these product decisions. The [task register](TASKS.md) records implementation authorisation separately.

| Decision | Approved policy | Consequence |
|---|---|---|
| v1.0 scope freeze | Configuration, Operations, and Audit Logs. Prioritise function, visual implementation, data integrity, published beta upgrade compatibility, and Marketplace readiness. | Authorise each milestone separately. |
| Numbering modes | Include existing, New records only, and Advanced minimum native GLPI ID for each of the four supported types. | Keep custom starts independent of native IDs. Preserve the beta threshold on upgrade. |
| Live allocation during backfill | Continue live numbering above the reserved historical range. | Retain reserved numbers after skips or cancellation and audit any gaps. |
| Migrated beta backfill | Allow one explicitly confirmed historical job within the existing series and threshold. | Preserve the locked settings and recover through the confirmed job. |
| Configuration locking | Keep the active series editable until its first reference is issued or reserved. Keep enablement independent. | A preview leaves setup editable. Protected changes after locking use series rotation. |
| Series rotation | Require a distinct prefix, reason, explicit confirmation, dedicated permission, and verified step-up. | Prior native IDs, issued references, and retired counters remain intact. |
| Strong authentication | Retain verified GLPI-native password confirmation for v1.0. Defer all additional confirmation methods to future versions. | Preserve native permissions and CSRF protection, and gate unsupported methods. |
| Audit retention | Retain indefinitely by default, subject to documented organisational retention and privacy obligations. Preserve history through upgrade and uninstall/reinstall. | Routine editing and deletion are unavailable. Configurable retention and CSV export are deferred. |
| Upgrade and recovery | Use non-destructive migrations and rehearse migration-aware deployment and recovery before development schema deployment. | The code-only deployment runner cannot restore database state. |
| Verification | Preserve existing regression coverage. Test 100, 10,000, and 100,000 records, with an optional 1,000,000-record run if resources permit. | Record automated evidence and provide owner browser checks for applicable milestones. |
| Mandatory visual deliverable | Implement the owner-approved mock-up within native GLPI components, themes, and security constraints. | Follow the [visual specification](../product/UI_DESIGN.md) and [acceptance checklist](UI_ACCEPTANCE.md). GLPI owns the step-up prompt. Example values in the concept are illustrative. |

Keep operational approvals and evidence in [TASKS.md](TASKS.md). Record later changes here with the owner decision, affected requirements, and verification impact.
