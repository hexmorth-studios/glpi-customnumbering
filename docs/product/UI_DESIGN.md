# Custom Numbering v1.0 visual design

This specification describes the approved visual direction for GLPI 12. Feature availability follows the authorised milestones in the [roadmap](../development/ROADMAP.md). The [product requirements](REQUIREMENTS.md), [architecture](../development/ARCHITECTURE.md), and [security model](../development/SECURITY_MODEL.md) govern behaviour. The [visual acceptance checklist](../development/UI_ACCEPTANCE.md) governs verification.

## Design objectives and approved concept

Give administrators a clear view of the selected record type, its numbering state, and the next safe action. Use native GLPI navigation and theme styles, consistent spacing and typography, and a layout that works at smaller widths and with a keyboard.

![Approved concept showing light and dark configuration layouts, a record-type selector, a historical preview panel, and a Start new series panel](design/v1.0-ui-concept.png)

Implementing the approved mock-up is mandatory for v1.0. The concept establishes the hierarchy of the three primary tabs, a record-type selector beside the active panel, and summaries for the current series, preview, and capacity. The two side panels illustrate separate Operations workflows. Use the layout as direction and let native GLPI components determine the exact spacing, colours, and panel geometry. The development badge, dates, references, and counts in the PNG are illustrative. Show actual version information and verified data where those elements are relevant. The supplied 1536 × 1024 PNG has SHA-256 `b659f121e42a9f45a9f7c1b518bbabd1cbe1c4d3c1be0092fc5b4797678936e1`.

## Navigation and permissions

| Tab | Purpose |
|---|---|
| Configuration | Select a record type and view or edit its numbering settings. Manage the existing reference column labels independently of its sequence. |
| Operations | Review current and retired series and recorded job history. Historical job controls follow their approved milestone. |
| Audit Logs | Read and filter the paginated administrative history under the audit-view permission. |

Use GLPI’s page shell, breadcrumbs, and tab pattern. Apply rights to tab visibility, controls, and the server requests behind them. If a permitted route is unavailable because the feature is gated, communicate that state without suggesting a write is possible. Direct requests without rights use the native denial state without revealing protected data. [GLPI tab API](https://glpi-developer-documentation.readthedocs.io/en/latest/plugins/tutorial.html#defining-tabs)

## Configuration tab

### Record-type selector

Present **Incident**, **Request**, **Change**, and **Problem** in that order. Pair each label with its enablement status when available. Keep selection distinct from enablement and expose the selected state to assistive technology. The desktop selector can sit beside the form as shown in the concept. At smaller widths use a native stacked or compact selector above the panel. Switching types loads that type’s settings, errors, and series information. Confine a rejected submission to the form that produced it.

### Form and preview

- Place the selected record-type heading, status, and **Enable numbering** switch together. Keep the switch independently editable for authorised administrators, including when a series is locked or exhausted.
- Group **Numbering mode**, **Custom prefix**, **Number width**, **Initial sequence number**, and **Minimum native GLPI ID** with their labels and help. Keep the minimum visible for every record type and mode. It is editable in Advanced mode while the series is unlocked. Explain that the initial sequence is the first custom number and that the native ID threshold is inclusive.
- Put the **Current series** and **Live reference preview** next to the form. Label a preview derived from editable fields as a draft. Keep the saved series and live counter in a separate summary. A disabled type may show a valid format preview, with its disabled status visible so the example carries no promise of allocation.
- Keep the protected fields editable before the active series issues or reserves its first reference. A preview leaves them editable. Once locked, show the current values as read-only, explain the lock, and show the **Reset Numbering** and **Start New Series** actions beneath the existing configuration area for authorised administrators. Keep the enablement status and the lock status separate.
- Keep the Ticket, Change, and Problem column labels in their own configuration group. Explain that the Ticket label applies to Incident and Request and that label changes affect reference presentation.
- Use server validation for saves. Provide a clear error summary and field guidance. Preserve and safely escape editable values after rejection, including the applicable enable switch and column labels, following CN-BUG-002. Keep protected values sourced from the saved series. A corrected submission follows the existing successful save and redirect behaviour.

| Numbering mode | Help text meaning |
|---|---|
| Include existing records | Number eligible new records when enabled. Assign references to existing records through a separately previewed and confirmed historical job. |
| New records only | Number eligible records from activation for the selected type. Existing records stay outside automatic numbering. |
| Advanced minimum native GLPI ID | Apply the inclusive native ID threshold to live numbering. A migrated beta series can have one explicitly approved historical job within its existing threshold. |

### Series statistics

Show these values only when backed by the verified current series. An unavailable value uses **Unavailable**, with a reason when known. Keep an observed zero distinct from missing information.

| Statistic | Meaning |
|---|---|
| Current series | The active series label or identifier and its start date when available. Display its saved prefix. |
| References issued | Count of references committed for the active series, including committed historical assignments. |
| Next available reference | The formatted next live number from the backend when one can be allocated. Clearly label any example or draft separately. |
| Next sequence number | The next live numeric counter value that can be issued within the configured width. Show exhaustion in place of an out-of-range sentinel. |
| Total numbering capacity | Usable numbers from the configured initial number through the maximum at the configured width, inclusive. |
| Remaining numbering capacity | Numbers still available to live allocation from the current counter within the width. Exclude reserved, issued, and skipped numbers. Clearly identify any preview of remaining capacity *after* a proposed reservation. |
| Reserved numbering capacity | Unissued numbers held for confirmed historical jobs. A preview reserves zero numbers. |
| Skipped numbers or audited gaps | Reserved numbers that will remain unissued after a skip or cancellation. Show only gaps tracked by the backend. |
| Sequence exhaustion | No live number remains within the configured width. CN-IMP-001 separates this state from invalid form input and unavailable counter data. |

The next counter can advance past a reservation or an audited gap. Use backend counts and capacity calculations and keep issued, pending reserved, skipped, and remaining categories distinct. Preserve full integer precision in the display, including at the widest supported sequence. Avoid deriving issued counts or legacy gaps from counter arithmetic in the browser.

## Status and state presentation

| Dimension | Visible states |
|---|---|
| Enablement | Enabled, Disabled |
| Setup | Configured, Not configured |
| Series | Editable or Locked, plus Exhausted when applicable |
| Operation | Pending, Running, Paused, Completed, Cancelled, Failed |

Use native semantic styles with readable text alongside any icon or colour. A type may be **Enabled**, **Locked**, and **Exhausted** at the same time. A failed operation identifies the outcome and shows a safe next action where available. Loading, empty, unavailable, invalid, and denied states each have distinct text. Follow CN-UI-001 for spacing between headings and badges and CN-UI-002 for readable badge text in both themes.

## Operations tab

Show current and retired series and a history of authorised jobs for the selected type. Offer historical preview and execution, pause, resume, and cancellation according to the actor’s rights, the current state, and the approved milestones. Series actions are on Configuration. Until an operation is delivered and enabled, the tab shows its available information without an actionable placeholder. Use the [storage and operation rules](../development/ARCHITECTURE.md) for state transitions and recovery.

### Historical numbering

1. Select a record type and eligible scope. Show its native GLPI ID range or cutoff separately from the custom reference sequence. Offer the migrated beta exception only when the backend confirms eligibility.
2. Prepare and review the sealed preview. Show the scope and range, eligible records, already-numbered records, records to assign, proposed first and last references, capacity, and warnings. Eligible records are those that meet the selection policy in the scanned scope. Already-numbered records are the eligible records with an issued reference. Records to assign are the eligible unnumbered records in the sealed candidate list. Show a no-results or unavailable state where the range cannot be proposed. Show the expected next live reference after reservation. Explain that preparing the preview assigns no references and reserves no numbers.
3. Require an administrative reason, explicit confirmation, and the verified native step-up. Recheck the preview on confirmation. Explain stale proposals and direct the operator to prepare and confirm a fresh preview.
4. Show successful reservation before processing begins. Explain that eligible live records continue to receive references above the reserved range while the type is enabled.
5. Display status, confirmed scope, committed assignments, skipped records, audited gaps, and safe failure information. Derive progress from committed backend data. Show pause, resume, and cancellation only when the current state and rights permit them. Explain that partial work and audited gaps survive cancellation and that resuming uses the existing reservation. An empty job list, loading, failure, and denied access have distinct states.

### Reset Numbering and Start New Series

Reset Numbering presents a choice between the selected record type and all four types. Give every affected type its own prefix, width and initial sequence controls. Review displays counts, first and last proposed references, the next available reference, remaining capacity, and paged old-to-new mappings. State that previous references can change and external copies will retain their old values. Require an explicit acknowledgement and reason.

Start New Series continues to compare the current and proposed settings and next reference. It preserves issued references, retires the previous series, and requires a distinct prefix. Both actions use native GLPI password confirmation.

The password input in the concept represents step-up only. Hand off to GLPI’s verified flow, then return to the same confirmed operation. The plugin collects the reason and acknowledgement as operation metadata. GLPI owns password collection and verification. Use the [security model](../development/SECURITY_MODEL.md) for replay, session, and permission checks. Present unsupported or cancelled step-up as a safe outcome without applying the proposal. [GLPI native reauthentication](https://glpi-developer-documentation.readthedocs.io/en/latest/devapi/reauthentication.html)

### Confirmation surfaces

Use a native GLPI dialog or page that clearly identifies the record type, action, consequences, and current proposal. Provide a visible cancel action, distinct confirmation text, and progress or error feedback. Keep the action guarded by current server state even during repeated submission. A dialog keeps focus within its controls while open and returns focus to its opener on dismissal. Use a full-page handoff when required by the native authentication flow.

## Audit Logs tab

Present a read-only, paginated history. Provide columns and appropriate search or filters for **date and time**, **administrator identity**, **record type**, **operation**, **previous value**, **new value**, **reason**, **outcome**, **affected record count**, and **operation identifier**. Show the display timezone and retain UTC event timestamps. For longer before-and-after values, offer a readable detail view rather than forcing the table beyond its container. Describe when a value does not apply.

Distinguish the first empty history from a filtered search with no matches. Show accessible loading and fetch-error feedback and the native denial state without exposing audit content. Preserve pagination and filter context when viewing event details. Audit history remains subject to the approved [retention and privacy policy](../development/SECURITY_MODEL.md#retention-and-privacy). Configurable retention and CSV export are deferred. The tab provides viewing and filtering.

## Reference presentation

Use consistent, safely escaped custom reference text in Incident, Request, Change, and Problem lists and detail headings. Preserve each native record ID, link target, search behaviour, and navigation. Keep a native ID fallback where a custom reference is absent. Keep records with no custom reference reachable through the same native routes and searches. Verify existing reference column labels and search integrations when adjusting spacing, badges, or display text.

## Themes, responsive layout, and accessibility

- Use native GLPI theme tokens and layout components, with common spacing for headings, badges, values, and controls. Test text legibility, badge spacing, borders, alerts, focus, and disabled/read-only styling in light and dark themes. For normal-sized status text, verify at least 4.5:1 contrast. [WCAG contrast minimum](https://www.w3.org/TR/WCAG22/#contrast-minimum)
- Stack the record selector, form, and series summary into a readable flow at smaller widths. Keep actions and feedback visible at increased zoom. On narrow screens, keep any wide audit table in its own clearly labelled scroll region or provide an accessible detail view.
- Give tabs, selector controls, switches, modal buttons, progress, and input errors accessible names and states. Use logical keyboard order, visible focus, and meaningful heading levels. Associate errors with their fields and announce important validation and progress updates without interrupting typing.
- Use native GLPI templates, CSS and JavaScript conventions, navigation, permission checks, and CSRF protection. Keep custom code local to the plugin and prefer existing components over additional frontend dependencies. Use safely escaped text for submitted, stored, and audited values. Follow the [migration and recovery requirements](../development/DEPLOYMENT.md) for schema-dependent UI.

## Known differences and M1 checks

| Concept element | Native-compatible direction |
|---|---|
| Styled navigation, selector, and side panels | GLPI documents tab support. Use its actual page shell and components. M1 confirms the permitted tab integration, selector layout, and whether operation steps fit a native panel or should use a full page. |
| Inline password field in Start new series | Replace the illustration with the native step-up handoff. M1 verified local GLPI password confirmation, replay and return behaviour, and denial of unsupported methods. A confirmation-only fallback is insufficient. |
| Prototype range, counts, capacity, and badges | Keep the visual hierarchy. M1 confirms theme tokens, keyboard behaviour, and responsive component fit. M2 verifies the data needed to make statistics authoritative. The mock-up figures and badge colours are illustrative examples. |
| Audit tab label and highlights | The PNG indicates where Audit Logs belongs. The read-only table, filters, permissions, and states follow this specification and the security model. |

## Milestone allocation

| Milestone | Visual scope |
|---|---|
| M0-UI | Preserve the approved concept and establish this specification and the acceptance checklist. |
| M1 | Verify native rights, step-up, tabs, and component capabilities and record limitations. |
| M2 | Provide accurate series, operation, and audit data while preserving beta configuration, counters, and references. |
| M3 | Deliver native tabs, selector, configuration layout and mode controls, live preview and statistics, lock and exhaustion indicators, Audit Logs, and the visual and reference presentation backlog. |
| M4 | Deliver Reset Numbering and Start New Series, before-and-after review, native confirmation, and current and retired series information. |
| M5 | Deliver the historical preview, confirmation, progress, pause, resume, cancellation, skipped records, and audited gaps. |
| M6 | Complete owner browser, visual, accessibility, permission, theme, compatibility, and regression verification. |
