# Custom Numbering v1.0 product requirements

Custom Numbering gives GLPI 12 administrators control over human-readable references for Incident, Request, Change, and Problem. It supports fresh installations and upgrades from the published beta. This document describes the approved v1.0 design. Implementation requires the authorisation recorded in the [task register](../development/TASKS.md).

## v1.0 scope freeze

The owner froze v1.0 around **Configuration**, **Operations**, and **Audit Logs**. Implementing the approved visual mock-up within native GLPI components and security constraints is a mandatory v1.0 deliverable. Prioritise working functionality, visual implementation, data integrity, published beta upgrade compatibility, and GLPI Marketplace readiness.

Sensitive administrative operations require verified fresh GLPI-native password confirmation. Additional confirmation methods are deferred to future versions. Keep unsupported methods safely gated and preserve native permissions, CSRF protection, and existing security controls.

## Numbering

Each record type has an independent sequence. Native GLPI IDs are immutable. The explicitly confirmed Reset Numbering operation is the sole exception to issued-reference immutability. The initial custom number is independent of the native ID.

| Mode | Eligibility |
|---|---|
| Include existing | Number eligible new records while enabled. Reset Numbering immediately rebuilds eligible records in this mode. The separate historical workflow applies through its own approved operation. |
| New records only | Number records through the creation hook from activation, ordered by the per-type allocation lock. This is the default for fresh installations, with numbering initially disabled. |
| Advanced minimum native GLPI ID | Number new records while enabled when their native ID meets the inclusive threshold. Each migrated beta series can have one approved historical job within its existing threshold. |

The active series is editable until it issues or reserves its first reference. A preview leaves it editable. Enablement stays independently editable.

**Reset Numbering** rebuilds references for the selected type or all four types. Configure the prefix, width and initial number independently for each affected type. Rebuild previously numbered and unnumbered eligible records in ascending native GLPI ID order, excluding deleted records and templates. The replacement uses Include existing mode and enables live numbering with the next available number after the rebuilt cohort. A series with assigned references locks immediately. Audit Logs retains old-to-new mappings and the previous series and counter survive retirement.

Reclassifying a ticket between Incident and Request preserves its issued reference and original numbering type and series. A selected-type reset excludes any eligible native record whose reference is attributed to another type. Those records keep their references and consume no proposed numbers. Their references still participate in namespace collision checks. Preview and Audit Logs show the excluded count by affected type and the preservation reason.

Each reset may affect at most 9,500 eligible mappings in its complete scope. The selected type and the combined all-type scope share the same fixed maximum. Eligible numbered and unnumbered records both count. Cross-type references protected by selected scope, deleted records and templates stay outside the count. Check the limit during preview and again inside the confirming transaction before changing numbering data. Explain the availability rationale and recommend maintenance-window rehearsal on representative resources. Historical Numbering, live allocation, Start New Series and total native population are outside the reset limit.

An explicitly confirmed all-type reset can reassign reclassified tickets according to their current native classification. An outstanding confirmed historical operation for any affected type blocks the whole reset. A historical job in a selected reset's excluded original type can continue because that type's references, counter and reservations stay protected.

Review the affected types, record counts, previous and proposed mappings, first, last and next references, and remaining capacity. Warn that external emails, reports and integrations will retain their existing copies. Allow intentional reuse of values from the confirmed scope and protect unaffected references and historical reservations. Use the same eligibility rules for preview, confirmation and execution. Revalidate native classification and reference attribution under the transaction locks and require a fresh review when either changes the reviewed cohort or exclusions. Commit all affected types together or preserve their complete previous state.

**Start New Series** retires the current series and starts at a distinct, non-conflicting prefix, including manually selected calendar- or financial-year conventions. Existing references stay intact. Both actions require an administrative reason, explicit confirmation and fresh GLPI-native password verification. [Security model](../development/SECURITY_MODEL.md) · [Architecture](../development/ARCHITECTURE.md)

## Historical jobs

- Preview eligible and already-numbered counts, exclusions, the proposed first and last references, available capacity, and the next live reference. Previewing leaves the database unchanged. Present the scope and cutoff before asking for confirmation.
- Reserve an approved range in deterministic native-ID order. Continue issuing live references above the reservation.
- GLPI processes bounded batches of up to 100 through the HistoricalNumbering automatic action. Recheck eligibility and reference ownership before assignment and resume from committed progress. Disabling numbering pauses the operation, and re-enabling permits authorised manual resume. Audit skips, failures, cancellations, and any resulting gaps. Issued and reserved numbers are never reused.
- Exclude any previously numbered record from Historical Numbering regardless of its current classification. Preserve issued references when records are reclassified or deleted. Leave native record IDs under GLPI control. A confirmed migrated beta job consumes the one-off approval. Recovery resumes the same job.

## Administrator experience

- **Configuration** presents the four record types, live previews, lock and exhaustion states, column labels, and validation feedback. Keep editable drafts visible following rejected saves.
- **Operations** presents previews, reason and confirmation, progress, pause, resume, and cancellation to authorised operators.
- **Audit Logs** provides read-only, paginated search and filtering for authorised viewers. Retain events across upgrades and uninstall/reinstall. Default to indefinite retention subject to documented organisational retention and privacy obligations.

Use native GLPI components in light and dark themes. Preserve native ID navigation and search behaviour when presenting custom references in lists and detail headings. The [roadmap](../development/ROADMAP.md) tracks the preview and display backlog. The [test matrix](../development/TEST_MATRIX.md) defines verification for fresh and upgraded installations.

The [visual design](UI_DESIGN.md) describes the owner-approved concept and UI states. The [visual acceptance checklist](../development/UI_ACCEPTANCE.md) defines evidence by milestone.
