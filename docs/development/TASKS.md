# v1.0 task register

This register records approval and review status. A roadmap entry or an approved design does not authorise implementation. Use the [task template](TASK_TEMPLATE.md) to record the exact baseline and permitted operations, and the [result template](RESULT_TEMPLATE.md) for evidence.

| Task | State | Evidence or next decision |
|---|---|---|
| M0 — Complete CN-BUG-002 | Integrated | PHP lint 35/35, quick scripts 9/9, configuration page checks 10/10, and owner browser checks 21/21. Integrated through [PR #6](https://github.com/hexmorth-studios/glpi-customnumbering/pull/6). |
| M0 — Establish permanent v1.0 documentation | Integrated | Product documentation and agent scope were reviewed separately from the bug fix in [PR #6](https://github.com/hexmorth-studios/glpi-customnumbering/pull/6). |
| M0-UI — Visual design foundation | Integrated | Owner confirmed completion at `2b90f9f` through [PR #8](https://github.com/hexmorth-studios/glpi-customnumbering/pull/8). Approved concept retained. See the [visual specification](../product/UI_DESIGN.md) and [acceptance checklist](UI_ACCEPTANCE.md). |
| M1 — Security and compatibility proof | Integrated | Owner authorised M1 from clean `develop` at `2b90f9f`. Integrated through [PR #9](https://github.com/hexmorth-studios/glpi-customnumbering/pull/9). The isolated proof passed 58 HTTP checks and the owner passed all 23 [browser checks](UI_ACCEPTANCE.md#m1-owner-browser-results). |
| M1-C — Complete M1 and freeze v1.0 scope | Integrated through PR #9 | Owner confirmed the M1 browser results and froze v1.0 around Configuration, Operations, and Audit Logs. Implementing the approved mock-up is mandatory. See the [decision register](DECISIONS.md). |
| M2 — Database foundation and upgrade | Owner accepted PASS — QUALIFIED | Isolated verification from `60ca41d` covered the published beta upgrade, restore, interrupted migration recovery, and lifecycle preservation. See the [deployment procedure](DEPLOYMENT.md) and UI-AC-05 through UI-AC-07. |
| M2-C — Final verification and publication | Integrated | Integrated through [PR #10](https://github.com/hexmorth-studios/glpi-customnumbering/pull/10). The owner confirmed that the v1.1 integration utility merged and synchronised `develop`. See the [test matrix](TEST_MATRIX.md#m2-migration-fixture). |
| M3 — Visual implementation, configuration and audit logs | Owner accepted PASS — QUALIFIED | Owner authorised M3 from `3d37f5f`. See UI-AC-08 through UI-AC-24 and the proposed [P7 deployment procedure](DEPLOYMENT.md#m3-proposed-p7-deployment). |
| M3-R1 — Owner visual feedback and regression remediation | Deployed to the isolated M3 fixture for owner retest | CN-M3-001, CN-M3-002, CN-M3-003, CN-M3-005, CN-M3-006 and CN-M3-007. See [M3 acceptance evidence](UI_ACCEPTANCE.md#m3--configuration-audit-and-main-ui). |
| M4 — Reset Numbering and Start New Series | Owner accepted PASS — QUALIFIED | Owner authorised the revised scope from develop at a520d41. See [UI-AC-25 through UI-AC-28A](UI_ACCEPTANCE.md#m4--reset-numbering-and-start-new-series) for automated results and the owner checklist. |
| M4-R1 — Atomic Reset Numbering | Deployed to the isolated owner fixture for browser testing | Selected and all-type reassignment in the existing M4 branch, with guarded fixture verification and isolated deployment authorised. [Acceptance](UI_ACCEPTANCE.md#m4--reset-numbering-and-start-new-series) |
| M4/G4 — Integration | Complete — Qualified | Integrated through [PR #12](https://github.com/hexmorth-studios/glpi-customnumbering/pull/12) at develop baseline 71762f2c121181582b0a192eb356837a4398b132. |
| M5 — Historical Numbering | Owner accepted PASS — QUALIFIED | Owner authorised implementation from the verified M4 baseline, disposable-copy verification, and isolated fixture deployment. Automated checks passed on GLPI 12.0.2. [Evidence and owner checklist](UI_ACCEPTANCE.md#m5--historical-numbering) |
| M6 | Planned | Separate owner authorisation required. |

M3-R1 authorisation covers local implementation, verification, and deployment to the existing isolated M3 browser fixture. Commit, publication, deployment elsewhere, fixture disposal, and M4 require separate owner authorisation. See the [roadmap](ROADMAP.md) for milestone scope and acceptance.
