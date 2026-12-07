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
| M2-C — Final verification and publication | Authorised for task branch and PR review | Owner authorised final regressions, removal of the explicitly listed M1 fixture resources, and publication through the integration utility. See the [test matrix](TEST_MATRIX.md#m2-migration-fixture). |
| M3–M6 | Planned | Authorise each milestone separately after its dependencies are verified. |

M2-C authorisation covers the reviewed commit, task branch push, pull request, and specified M1 fixture cleanup. Merge, deployment, release, disposal of other resources, and M3 require separate owner authorisation. See the [roadmap](ROADMAP.md) for milestone scope and acceptance.
