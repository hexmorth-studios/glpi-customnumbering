# Custom Numbering v1.0 visual acceptance

This is the future verification checklist for the [approved visual design](../product/UI_DESIGN.md). Each criterion starts **NOT TESTED**. M0-UI verifies the documents, concept image, and existing regression suite. Those checks do not verify the proposed interface. Run each criterion only in an authorised [milestone](ROADMAP.md#technical-milestones).

## Verification and evidence

| Method | Evidence type |
|---|---|
| Automated | Standalone or browser regression result with the tested commit. |
| Database-backed | Assertions against a disposable GLPI/MariaDB fixture, including before-and-after state where applicable. |
| Owner browser | Owner-observed walkthrough of the positive and negative scenarios. |
| Visual | Sanitised screenshots or measurements with theme, viewport, and zoom recorded. |
| Security | Observed allow and deny outcomes for the relevant profile, route, and authentication method. |
| Accessibility | Keyboard and assistive technology observations, accessible names and states, and measured contrast where applicable. |

For each result, capture the criterion ID, commit, GLPI build, fixture or profile, verification method, and observed outcome using the [result template](RESULT_TEMPLATE.md). Use synthetic data and remove sensitive material from evidence. Record manual browser results separately from automated ones. The [test matrix](TEST_MATRIX.md) retains the baseline checks and integration requirements.

## M1 — Security and compatibility proof

| ID | Milestone | Scenario | Expected behaviour | Verification | Required evidence | Status |
|---|---|---|---|---|---|---|
| UI-AC-01 | M1 | Native component fit | The supported GLPI build provides a viable native tab, selector, and panel or page for the approved layout. Existing GLPI navigation remains in place. | Owner browser, visual | PASS — owner-verified native shell, tabs, selector and full-page confirmation. Panel handoff remains unverified. |
| UI-AC-02 | M1 | Permissions and protected routes | Configuration, historical actions, series changes, and audit views enforce their applicable rights at the server. A direct unauthorised request or invalid CSRF action reveals no protected data and causes no write. | Automated, security | PASS — automated server rights and CSRF tests, plus owner administrator and restricted browser checks in proof scope. |
| UI-AC-03 | M1 | Verified native step-up | A supported GLPI-native method proves fresh step-up for the matching actor and operation. Fallback, bypass, stale, mismatched, and replayed intent are denied. The plugin presents no credential field. | Security, automated, owner browser | PASS — GLPI-native local password proof in HTTP and owner browser. Unsupported methods remain gated. |
| UI-AC-04 | M1 | Component accessibility | The chosen native selector, tabs, and confirmation surface support visible focus, accessible labels, and keyboard entry and exit. A full-page fallback is identified if a native panel cannot support the flow. | Accessibility, owner browser | PASS — owner accessibility checks on the selected native controls and full-page confirmation. |

### M1 observed evidence

The fixture used the M1 diff over `2b90f9f`, GLPI 12.0.2, PHP 8.5.12 and MariaDB 11.8.9. The beta configuration route ran alongside the separate proof fixture.

| Criterion | Observed result |
|---|---|
| UI-AC-01 | PASS — owner-verified native shell, tabs, selector and full-page confirmation. Panel handoff remains unverified. |
| UI-AC-02 | PASS — automated server rights and CSRF tests, plus owner administrator and restricted browser checks in proof scope. |
| UI-AC-03 | PASS — GLPI-native local password proof in HTTP and owner browser. Unsupported methods remain gated. |
| UI-AC-04 | PASS — owner accessibility checks on the selected native controls and full-page confirmation. |

### M1 owner browser results

The owner reported **23/23 PASS** on the M1 fixture. These are owner-reported group totals. The automated evidence above covers the server-side outcomes independently.

| Browser check group | Result | Criteria |
|---|---|---|
| Native interface | 6/6 PASS | UI-AC-01 |
| Accessibility | 5/5 PASS | UI-AC-04 |
| Administrator verification | 6/6 PASS | UI-AC-02, UI-AC-03 |
| Restricted authentication | 6/6 PASS | UI-AC-02, UI-AC-03 |

The results cover the selected full-page confirmation on GLPI 12.0.2. Panel handoff, the final implementation of the approved mock-up, and production operation and audit routes remain subject to the later milestones.

### M1 owner browser checks

Use the isolated fixture and fixture-only credentials. The proof overview is at `/plugins/cnm1proof/front/proof.php`. The beta settings page is at `/plugins/customnumbering/front/config.php`. Use separate browser profiles for each account and for the Apache external sign-in endpoint.

1. Sign in as `cnm1-admin`. In the proof overview, switch among **Configuration**, **Operations** and **Audit Logs**. Verify the GLPI shell stays visible and the configuration link opens the beta form. In Operations, open both operation proof pages. Check the four record types in order, the confirmation review, and the native full-page verification handoff. Capture the overview and one review in light and dark themes at desktop and a narrow viewport. Record viewport and zoom.
2. Tab to each control and back out with Shift+Tab. Check the desktop tabs and the compact **Select a tab** at narrow width. Inspect the computed accessible names for the tab controls, **Record type**, **Reason**, acknowledgement, **Verify with GLPI**, and the native password control. Use arrow keys on the record selector. Verify visible focus, keyboard activation, access to **Cancel**, and usable focus after returning. Record missing names, focus traps or clipping. Retain the full-page confirmation when a panel cannot support the flow.
3. In a fresh local session, choose a record type, enter a synthetic reason and acknowledge the proof. Select **Verify with GLPI**, cancel once, and check the return to the proof overview. Repeat with a wrong password and verify GLPI shows failure. Then enter the fixture password and confirm that the browser replays to **Verification complete**. Start the other operation immediately. It should prompt again. Review contains no credential field and successful proof changes no numbering data.
4. Sign in as `cnm1-audit`. Check that Audit Logs is available, and that direct URLs to the beta configuration or either operation proof are denied. Repeat the restricted checks as `cnm1-denied`, and confirm that `cnm1-scoped` cannot reach either instance-wide confirmation. Use `/plugins/cnm1proof/front/confirm.php?operation=historical` and `/plugins/cnm1proof/front/confirm.php?operation=rotation`.
5. Open the separate Apache-authenticated fixture endpoint and sign in as `cnm1-external`. Open either operation proof. Verify the unavailable state and absence of a continuation control. Provider-backed strong authentication beyond the verified local password path has no positive M1 browser case.

Record outcomes under UI-AC-01 through UI-AC-04. Exclude credentials, active prompt identifiers and session details from screenshots or recordings. Record any later browser findings alongside the owner results.

## M2 — Verified UI data sources

| ID | Milestone | Scenario | Expected behaviour | Verification | Required evidence | Status |
|---|---|---|---|---|---|---|
| UI-AC-05 | M2 | Series statistics contract | The data distinguishes series identity, issued, next, total, remaining, reserved, skipped, and exhausted values, with an explicit unavailable state. It handles non-default starts, reservations, and exact large counters. | Database-backed, automated | Expected and observed values from populated, exhausted, and unavailable fixtures. | PASS — database-backed contract. Verified non-default starts, exact large decimals, populated reservations and skips, exhaustion, and unavailable states. |
| UI-AC-06 | M2 | Upgrade display inputs | A beta upgrade retains configuration, column labels, counters, issued references, native IDs, and applicable audit history. The UI can resolve the correct current values and legacy series without inventing counts. | Database-backed | Before-and-after upgrade snapshot and retained history checks. | PASS — published beta upgrade preserved the protected snapshot and resolved all four inaugural series and the three labels. |
| UI-AC-07 | M2 | Operations and audit contracts | The data provides stable operation identifiers, candidate counts, committed progress, and audit event fields, including empty states. Retained audit data survives upgrade and uninstall/reinstall. | Database-backed | Fixture results for empty and populated data and preserved audit events. | PASS — empty and populated storage contracts, committed progress and audit pagination verified. Nine table data sets matched after reinstall. |

### M2 observed evidence

The M2 diff over `60ca41d` was exercised on GLPI 12.0.2, PHP 8.5.12, and MariaDB 11.8.9 with isolated synthetic data. The published beta archive matched its published checksum. The beta snapshot matched across a paired restore, an interrupted upgrade and retry, and a separate upgrade from the restored beta. Four existing references retained their text, native IDs, sequence numbers, and timestamps. The upgrade preserved the four configuration and counter pairs, the exhausted counter, and all three labels.

The series contract returned decimal text for an exact next number above JavaScript's safe integer range. A populated fixture reconciled one issued reference, one reserved candidate, one skip, and the remaining capacity. Exhaustion returned no next number or reference. The interrupted version returned unavailable. Synthetic operations verified the active-job uniqueness constraint, stable IDs, committed ordinal, candidate counts, and audit detail and pagination. Native uninstall and reinstall preserved every plugin table row, including the populated audit and operation fixtures. The beta had no audit table before upgrade. Product rendering and historical execution belong to later milestones.

## M3 — Configuration, audit, and main UI

| ID | Milestone | Scenario | Expected behaviour | Verification | Required evidence | Status |
|---|---|---|---|---|---|---|
| UI-AC-08 | M3 | Plugin navigation and availability | Configuration, Operations, and Audit Logs use the native shell. Rights govern visibility and access. Undelivered or unauthorised features present no operational controls. | Owner browser, security, visual | Views for an authorised and a restricted profile showing the real available actions. | HTTP PASS — Operations explains the available read-only views and the M4 and M5 gates. The fixture checks cover native permissions and direct denial. |
| UI-AC-09 | M3 | Four-type selector | Incident, Request, Change, and Problem each show their own values, statuses, preview, and series. Switching changes selection without writing to another type. | Automated, owner browser | All four selections with distinct fixtures and unchanged stored values after navigation. | HTTP PASS — all four selections, distinct values, and identical snapshots after navigation. |
| UI-AC-10 | M3 | Normal configuration and mode help | All three modes have clear descriptions. The minimum native GLPI ID stays visible and is editable only in unlocked Advanced mode. Initial sequence and native ID threshold are distinct. | Automated, owner browser | Three mode views showing the minimum field and its editability. | HTTP and Chromium PASS — all four locked types show the stored minimum. An editable fixture verified all three modes and Advanced-only validation. |
| UI-AC-11 | M3 | Editable and protected states | Setup is editable before first issue or reservation. Previewing leaves it editable. A locked type shows saved protected values as read-only and authorised series guidance. | Database-backed, owner browser | Views before issue or reservation, after preview, and after locking, with the corresponding fixture state. | HTTP PASS — editable draft before issuance, read-only fields after issuance, and unchanged preview browsing snapshot. |
| UI-AC-12 | M3 | Enabled and disabled states | The switch correctly toggles enablement independently of lock and exhaustion. The disabled state reads clearly while saved settings and references remain intact. | Automated, database-backed, owner browser | Toggle results and before-and-after settings, counters, and references. | HTTP PASS — exhausted type toggled off and back on with unchanged counters and references. |
| UI-AC-13 | M3 | Invalid numbering save | The page shows validation guidance, retains and escapes editable values of the rejected form, and keeps protected fields and other forms correct. A corrected save follows the native success path. | Automated, owner browser, security | Failed and corrected submissions with rendered values and safe saved state. Preserve CN-BUG-002 coverage. | HTTP and standalone PASS — escaped draft retained, rejection audited, and corrected save redirected. |
| UI-AC-14 | M3 | Column label settings | Reference columns under Display settings opens the dedicated panel. Existing Ticket, Change, and Problem labels remain independently configurable. Rejected edits stay in the label form and a corrected save changes presentation only. | Automated, database-backed, owner browser | Dedicated panel, permission denial, label rejection and resubmission with unchanged numbering data. | HTTP and standalone PASS — routing, permissions, escaped rejected values, save redirect and retained numbering state. |
| UI-AC-15 | M3 | Draft and saved preview | Editing eligible fields updates a clearly labelled preview without consuming a number. The saved next reference and draft preview remain distinguishable. Invalid input has its own empty or invalid preview state and guidance. | Automated, owner browser | Valid, invalid, and disabled preview views with unchanged counters. | HTTP and Chromium PASS — all three modes, exact large draft numbers, invalid input and disabled preview checked with editable PHP fixture markup. |
| UI-AC-16 | M3 | CN-IMP-001 exhausted preview | Exhausted, invalid, and unavailable have distinct visible states. Exhaustion shows no allocatable sentinel or misleading next reference. The enable switch still behaves correctly. | Automated, database-backed, owner browser | Three state captures and an exhausted toggle with counter and reference invariants. | HTTP PASS — invalid draft, exhausted series and unavailable series are distinct. Exhausted toggle preserves its sentinel. |
| UI-AC-17 | M3 | Accurate series summary | The summary reflects verified current-series data, clearly separating issued, reserved, skipped, and remaining quantities. It shows true zero separately from unavailable data and follows GLPI number grouping. | Database-backed, visual | Displayed values reconciled to verified fixtures, including an unavailable field and an 18-digit count. | HTTP and standalone PASS — saved data, reservations, skips, next reference and exact 18-digit capacity grouping. |
| UI-AC-18 | M3 | Setup and combined statuses | Configured, Not configured, Enabled, Disabled, Locked, and Exhausted use clear labels. Independent statuses can coexist and loading or unavailable data cannot look like saved settings. | Automated, visual, accessibility | Label and accessibility observations across populated, empty, and unavailable fixtures. | HTTP PASS — configured, locked, disabled, exhausted and unavailable states. Browser accessibility pending. |
| UI-AC-19 | M3 | Populated audit history | All prescribed audit fields are accessible in a read-only paginated view with useful filters and readable before-and-after details. Timestamps use GLPI's effective timezone and date and time display. Date filters use the same timezone. | Database-backed, owner browser, security | Filtered and paginated sample results matched to sanitised fixture events, including UTC values and local date boundaries. | HTTP, database and Chromium PASS — native date format, timezone, inclusive filters and pagination. The database check preserved both UTC instants in the repeated DST hour. |
| UI-AC-20 | M3 | Audit empty, loading, error, and denial | Initial empty history, no results, loading, failure, and denied access are distinguishable. Denial leaks no entries. Routine edit, delete, export, and retention controls are absent. | Automated, owner browser, security, accessibility | State captures and profile checks showing no protected rows or mutation controls. | HTTP PASS — empty, no results, injected database failure, denial and read-only routes. Browser loading feedback pending. |
| UI-AC-21 | M3 | CN-UI-001 heading and badge spacing | Record-type headings, badges, and the enable switch align with readable spacing. Long labels wrap without overlap. | Visual, owner browser | Light and dark views at desktop and narrower widths with long labels. | Chromium PASS — heading, badges, switch and lock indicators reflowed in the tested GLPI palettes. Owner retest pending. |
| UI-AC-22 | M3 | CN-UI-002 badge contrast | Status text remains readable on its badge in both themes, reaching 4.5:1 for normal-sized status text. Text or icon labelling accompanies colour. | Visual, accessibility | Measured foreground/background ratios and accessible labels in both themes. | CSS and Chromium PASS — the six badge pairs measured at least 9.17:1. The Configuration panel passed scoped axe WCAG checks in both tested GLPI palettes. |
| UI-AC-23 | M3 | Four-type reference presentation | Incident, Request, Change, and Problem lists and headings show the correct custom reference. Native IDs, links, searches, and navigation still work. Items without a reference remain reachable with a native ID fallback. | Automated, owner browser, visual | List and detail captures for each type with and without a reference, plus link and search results. | HTTP and Chromium PASS — native searches, rendered ID replacement and fallback, numeric ID sorting, links and detail headings passed for all four types. See the native list limitation below. |
| UI-AC-24 | M3 | Responsive configuration | The selector, form, summary, and actions remain usable at desktop and smaller widths and at zoom. Keyboard focus and reading order follow the reflowed layout. | Visual, accessibility, owner browser | Recorded viewport and zoom captures, keyboard order, and any native shell limitation. | Chromium PASS — the locked Advanced form fit at 1440 × 900 and 1280 × 800. Narrow checks covered 768, 720 and 390 CSS pixels and keyboard order. Browser zoom controls and screen readers remain for owner retest. |

### M3 owner browser checklist

Run on the approved isolated fixture or after an explicitly approved P7 deployment. Capture the theme, viewport, zoom, and profile with each result.

1. **Navigation and theme.** Open Custom Numbering from the GLPI Tools menu. Switch between Configuration, Operations and Audit Logs as an administrator. Repeat as a configuration-only user, an operator, an auditor, and an ungranted user. Check direct URL denial. Confirm that the Operations page has read-only data and no historical or rotation action.
2. **Configuration and layout.** For each type, compare the selector badge, saved fields and grouped statistics with the fixture. Change all three modes on an editable series and check that the minimum native ID stays visible and becomes editable in Advanced mode. Enter an invalid draft, correct it, and compare the saved and draft previews. Verify the lock indicators, exhausted toggle and unavailable series. Open Reference columns under Display settings and verify independent column label edits. Try both GLPI themes at desktop width, narrow width, and 200% zoom. Verify focus visibility, label announcements, keyboard order, and long headings and badges.
3. **Audit Logs.** Filter by type, action, actor, outcome, dates and operation ID as applicable. Change GLPI date and timezone preferences, then confirm that the displayed timezone and the inclusive date filters agree. Open details, navigate older results, and return to the latest results with the filter retained. Check no-match and error feedback and keyboard access to the scrollable results.
4. **Native references.** Include the Custom Numbering search option in each native list through Display preferences or reference criteria. Compare numbered and unnumbered incidents, requests, changes and problems. Confirm that the visible ID presentation uses the configured column label and falls back to the numeric ID. Sort by the native ID column, search by reference using Contains and by numeric ID, and follow the record links. Check the detail heading after its GLPI tab loads.

GLPI 12.0.2 supplies reference values to the list through the plugin search option. A list that supplies only the native ID column retains the native presentation until the reference option is included. When both columns are present, the combined display keeps numeric GLPI ID sorting. The separate native reference sort is available when the reference column is displayed on its own.

### M3-R1 observed evidence

The M3-R1 working tree over `3d37f5f` was deployed in place as `1.0.0-dev.3.1` on the existing GLPI 12.0.2, PHP 8.5.12, and MariaDB 11.8.9 fixture. The deployment verified the staged runtime checksums, used GLPI's native deactivate, install and activate commands, and kept a rollback copy of the previous files. Before-and-after snapshots matched for the ready schema, four configurations, counters and references, three display labels, native records, synthetic accounts, profile grants, operations, and existing audit history. Rejected test requests appended audit entries.

The 55 HTTP and fixture assertions and three GLPI runtime scripts passed. Chromium exercised the native light and dark palettes, both desktop viewports, responsive reflow, keyboard order, the dedicated Reference columns panel, all four types in native lists and detail headings, and Audit Logs with an alternate native date format and timezone. Editable preview interaction used the standalone PHP fixture because all four browser-fixture series already had issued references. Owner retest is pending.

### M3-R2 observed evidence

Build `1.0.0-dev.3.2` was deployed to the existing isolated fixture. The 10 standalone scripts and 18 read-only HTTP checks passed. Chromium verified the field order, matching headings, inline series prefix and date, and four Configuration statistics in the native light and dark palettes. The locked Advanced view fit at 1440 × 900 and 1280 × 800 and reflowed down to 390 CSS pixels. A dark-palette check used an alternate GLPI date preference. An editable PHP fixture confirmed that the mode message updates for all three modes, the minimum native ID is shown in Advanced mode, and the draft updates independently of the saved preview.

Operations retained the additional active-series totals beside the existing job history. The final snapshot matched the starting configuration, counters, references, accounts, native records, grants, and full audit history. Owner retest is pending.

### M3-R3 observed evidence

Build `1.0.0-dev.3.3` was deployed to the existing isolated fixture. Ten standalone tests and 18 read-only HTTP checks passed. Chromium checked all four locked minimum fields, desktop alignment at 1440 and 1280 CSS pixels, responsive reflow down to 390 CSS pixels, and keyboard and axe checks in the native light and dark palettes. Series status displayed its distinct header, theme-appropriate row surface, and numeric chips, including a warning treatment for zero remaining. An editable PHP fixture verified that mode changes keep the minimum visible and apply its validation in Advanced mode.

Configuration, counters, references, synthetic fixture data, and the full audit history matched the starting snapshot. Owner retest is pending.

### M3-R4 observed evidence

Build `1.0.0-dev.3.4` was deployed to the existing isolated fixture. Ten standalone tests and 18 read-only HTTP checks passed. Chromium verified equal input widths, the edges shared with Numbering mode, the Series status baseline at the minimum ID input, and equal statistic row heights at 1440 and 1280 CSS pixels in both themes. The layout reflowed to 390 CSS pixels. An editable form fixture verified the same alignment with field guidance and exercised live mode changes. Configuration showed the series prefix and start date together, and Operations retained the series identifier.

The pre-deployment snapshot matched the final data after accounting for three separately audited Incident enablement changes during deployment. The reconciling check ran in memory. Final read-only checks preserved the resulting configuration, counters, references, and complete audit history.

### M3 final owner acceptance

On 8 December 2026, the owner accepted the final
M3-R4 visual implementation.

The owner confirmed restoration of custom reference
ID presentation and accepted the final configuration
layout following refinements M3-R1 through M3-R4.

Accepted visual changes include field alignment,
minimum native GLPI ID visibility, current series
presentation, next reference preview, series status,
numbering mode guidance and the dedicated Reference
columns navigation item.

M3 is accepted as PASS — QUALIFIED.

Automated evidence and existing qualifications remain
applicable. Browser checks not explicitly completed
by the owner remain unverified by the owner.

## M4 — Start new series

| ID | Milestone | Scenario | Expected behaviour | Verification | Required evidence | Status |
|---|---|---|---|---|---|---|
| UI-AC-25 | M4 | Series comparison | The panel shows the selected type, active series and settings, and the proposed prefix, width, start, and eligibility. Current and retired series are visibly distinguished. | Owner browser, visual | Before-and-after preview and current/retired series views. | NOT TESTED |
| UI-AC-26 | M4 | Invalid proposal and collision | A missing reason, invalid settings, or colliding namespace blocks rotation with specific guidance. The saved series and references remain intact. | Automated, database-backed, owner browser | Rejected proposals with validation feedback and unchanged series snapshots. | NOT TESTED |
| UI-AC-27 | M4 | Secure confirmation and cancellation | The action requires explicit acknowledgement and native step-up. Cancelling, denial, or expired intent leaves the original series active. The plugin presents no password input. | Security, automated, owner browser | Successful handoff and cancellation, expiry, and denial evidence without credentials. | NOT TESTED |
| UI-AC-28 | M4 | Successful rotation | After confirmed rotation the new series is visible, the original is retired, and previous references stay unchanged. The new series is editable until its first issue or reservation. | Database-backed, owner browser | Before-and-after series, references, counter and audit evidence, plus the resulting UI. | NOT TESTED |

## M5 — Historical numbering

| ID | Milestone | Scenario | Expected behaviour | Verification | Required evidence | Status |
|---|---|---|---|---|---|---|
| UI-AC-29 | M5 | Scope and preview | The sealed preview shows the type, native ID range, scope, eligible and already-numbered counts, assignments, first/last reference, capacity, and warnings. It handles empty or insufficient-capacity results without assigning references. | Database-backed, automated, owner browser | Counts and proposed range reconciled to fixtures, including the migrated beta allowance and unchanged counters before confirmation. | NOT TESTED |
| UI-AC-30 | M5 | Confirm or reject preview | Explicit confirmation and a reason precede verified step-up and reservation. Cancellation, stale proposals, unsupported step-up, and lost rights safely stop the operation. | Security, database-backed, owner browser | Confirmed and rejected intent results, correct UI messaging, and absence of writes for rejected operations. | NOT TESTED |
| UI-AC-31 | M5 | Reserved range and live numbering | Show remaining capacity and the reserved range after confirmation. Explain that live issuance continues above the reservation while enabled. Use verified values throughout. | Database-backed, owner browser | Confirmed operation display and observed concurrent live and historical references. | NOT TESTED |
| UI-AC-32 | M5 | Progress and completion | Pending, Running, and Completed states show committed assignments, skipped records, and audited gaps with clear text and accurate progress. | Database-backed, visual, accessibility | State captures and event counts matched to committed rows, plus announcement checks. | NOT TESTED |
| UI-AC-33 | M5 | Pause, resume, and cancellation | The allowed controls reflect current rights and status. Pausing or disabling stops new batches, resuming uses the saved reservation, and cancelling preserves issued numbers and reports gaps. | Database-backed, owner browser, security | State transitions, permission checks, and before-and-after reservations and issued references. | NOT TESTED |
| UI-AC-34 | M5 | Failure and unavailable operations | Failed jobs show safe reasons, completed work, and authorised recovery options. Empty, loading, and denied states offer accurate feedback. Retry does not duplicate references. | Automated, database-backed, owner browser | Failed and resumed fixture evidence, user-visible outcomes, and duplicate checks. | NOT TESTED |

## M6 — Final visual and functional verification

| ID | Milestone | Scenario | Expected behaviour | Verification | Required evidence | Status |
|---|---|---|---|---|---|---|
| UI-AC-35 | M6 | Both native themes | All delivered tabs, record-type views, dialogs, audit and operation states use readable native light and dark styles. | Visual, owner browser | Theme comparison captures covering the delivered workflows and backlog items. | NOT TESTED |
| UI-AC-36 | M6 | Reflow and zoom | At smaller widths and increased zoom, headings, status, and actions stay legible and reachable. Any wide data table remains usable within its own region. | Visual, accessibility, owner browser | Desktop and narrow/zoom captures with viewport and zoom recorded and any native constraints documented. | NOT TESTED |
| UI-AC-37 | M6 | Keyboard and assistive technology | Tabs, selector, forms, dialogs, progress, and audit controls have logical focus, names, roles, and states. Users can find errors, dismiss dialogs, and return focus without a trap. | Accessibility, owner browser | Keyboard traversal and assistive technology observations, including errors and progress. | NOT TESTED |
| UI-AC-38 | M6 | Release regression and permissions | The existing regression suite and the delivered workflows pass on the supported build. Approved roles see only their allowed data and actions. Native IDs, references, counters, and retained audit history remain intact. | Automated, database-backed, security, owner browser | Full suite and owner results with version matrix and invariant snapshots. | NOT TESTED |
