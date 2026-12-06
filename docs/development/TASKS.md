# v1.0 task register

This register records approval and review status. A roadmap entry or an approved design does not authorise implementation. Use the [task template](TASK_TEMPLATE.md) to record the exact baseline and permitted operations, and the [result template](RESULT_TEMPLATE.md) for evidence.

| Task | State | Evidence or next decision |
|---|---|---|
| M0 — Complete CN-BUG-002 | Authorised, pending owner review and integration | PHP lint 35/35, quick scripts 9/9, configuration page checks 10/10, and owner browser checks 21/21. Review the focused fix commit and CI before integration. |
| M0 — Establish permanent v1.0 documentation | Authorised, pending owner review and integration | Review the documentation commit separately from the bug fix. |
| M1 — Security and compatibility proof | Awaiting separate owner authorisation | Start after M0 integration. Confirm the supported GLPI build and step-up verification matrix. |
| M2–M6 | Planned | Authorise each milestone separately after its dependencies are verified. |

M0 authorises local work, verification, and publication of the task branch for review. Merge and release decisions remain with the owner. See the [roadmap](ROADMAP.md) for milestone scope and acceptance.
