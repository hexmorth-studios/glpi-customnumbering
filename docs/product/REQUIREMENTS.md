# Custom Numbering v1.0 product requirements

Custom Numbering gives GLPI 12 administrators control over human-readable references for Incident, Request, Change, and Problem. It supports fresh installations and upgrades from the published beta. This document describes the approved v1.0 design. Implementation requires the authorisation recorded in the [task register](../development/TASKS.md).

## v1.0 scope freeze

The owner froze v1.0 around **Configuration**, **Operations**, and **Audit Logs**. Implementing the approved visual mock-up within native GLPI components and security constraints is a mandatory v1.0 deliverable. Prioritise working functionality, visual implementation, data integrity, published beta upgrade compatibility, and GLPI Marketplace readiness.

Sensitive administrative operations require verified fresh GLPI-native password confirmation. Additional confirmation methods are deferred to future versions. Keep unsupported methods safely gated and preserve native permissions, CSRF protection, and existing security controls.

## Numbering

Each record type has an independent sequence. Native GLPI IDs and previously issued references are immutable. The initial custom number is independent of the native ID.

| Mode | Eligibility |
|---|---|
| Include existing | Number eligible new records while enabled. Existing records receive references through an explicitly approved historical job. |
| New records only | Number records through the creation hook from activation, ordered by the per-type allocation lock. This is the default for fresh installations, with numbering initially disabled. |
| Advanced minimum native GLPI ID | Number new records while enabled when their native ID meets the inclusive threshold. Each migrated beta series can have one approved historical job within its existing threshold. |

The active series is editable until it issues or reserves its first reference. Preparing a preview leaves it editable. Enablement stays independently editable. After the series locks, an authorised administrator can start a distinct series with a new prefix and revised width, initial number, or eligibility. Starting a series requires a reason, explicit confirmation, and verified GLPI-native step-up. It preserves previous references and the retired counter. The instance-wide authorisation and collision rules are in the [security model](../development/SECURITY_MODEL.md) and [architecture](../development/ARCHITECTURE.md).

## Historical jobs

- Preview eligible and already-numbered counts, the proposed first and last references, and available capacity. Present the scope and cutoff before asking for confirmation.
- Reserve an approved range in deterministic native-ID order. Continue issuing live references above the reservation.
- Process bounded batches, recheck eligibility and reference ownership before assignment, and resume safely from committed progress. Audit skips, failures, cancellations, and any resulting gaps. Issued and reserved numbers are never reused.
- Preserve issued references when records are reclassified, deleted, or already numbered. Leave native record IDs under GLPI control. A confirmed migrated beta job consumes the one-off approval. Recovery resumes the same job.

## Administrator experience

- **Configuration** presents the four record types, live previews, lock and exhaustion states, column labels, and validation feedback. Keep editable drafts visible following rejected saves.
- **Operations** presents previews, reason and confirmation, progress, pause, resume, and cancellation to authorised operators.
- **Audit Logs** provides read-only, paginated search and filtering for authorised viewers. Retain events across upgrades and uninstall/reinstall. Default to indefinite retention subject to documented organisational retention and privacy obligations.

Use native GLPI components in light and dark themes. Preserve native ID navigation and search behaviour when presenting custom references in lists and detail headings. The [roadmap](../development/ROADMAP.md) tracks the preview and display backlog. The [test matrix](../development/TEST_MATRIX.md) defines verification for fresh and upgraded installations.

The [visual design](UI_DESIGN.md) describes the owner-approved concept and UI states. The [visual acceptance checklist](../development/UI_ACCEPTANCE.md) defines evidence by milestone.
