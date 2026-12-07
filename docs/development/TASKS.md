# v1.0 task register

This register records approval and review status. A roadmap entry or an approved design does not authorise implementation. Use the [task template](TASK_TEMPLATE.md) to record the exact baseline and permitted operations, and the [result template](RESULT_TEMPLATE.md) for evidence.

| Task | State | Evidence or next decision |
|---|---|---|
| M0 — Complete CN-BUG-002 | Integrated | PHP lint 35/35, quick scripts 9/9, configuration page checks 10/10, and owner browser checks 21/21. Integrated through [PR #6](https://github.com/hexmorth-studios/glpi-customnumbering/pull/6). |
| M0 — Establish permanent v1.0 documentation | Integrated | Product documentation and agent scope were reviewed separately from the bug fix in [PR #6](https://github.com/hexmorth-studios/glpi-customnumbering/pull/6). |
| M0-UI — Visual design foundation | Local documentation awaiting owner review | Approved concept retained. See the [visual specification](../product/UI_DESIGN.md) and [acceptance checklist](UI_ACCEPTANCE.md). |
| M1 — Security and compatibility proof | Awaiting separate owner authorisation | Verify supported GLPI build, step-up paths, and native UI capabilities. |
| M2–M6 | Planned | Authorise each milestone separately after its dependencies are verified. |

M0-UI authorises local documentation and verification only. Committing, publication, and UI implementation require separate owner authorisation. See the [roadmap](ROADMAP.md) for milestone scope and acceptance.
