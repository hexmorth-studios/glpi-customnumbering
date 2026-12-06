# Task result: <ID>

Status: PASS / PASS — QUALIFIED / FAIL / STOP / NOT RUN (choose based on evidence)
Baseline and resulting workspace revision: <commit; note uncommitted diff if applicable>
Scope: <approved scope and any deviations>

## Changes
| File | Reason |
|---|---|
| <path> | <reason> |

## Verification
| Check / command | Environment identifier (sanitized) | Exit/result | Evidence |
|---|---|---|---|
| <check> | <isolation verified?> | <PASS/FAIL/NOT RUN> | <actual outcome> |

## Acceptance criteria
Map each criterion to observed evidence. Distinguish verified results, assumptions and skipped checks.

## Safety and review
- Scope and protected-resource checks: <observed outcome>
- Remaining failures, risks or compatibility limits: <details>
- Rollback: <reversible steps; no execution without approval>
- Git/release/deployment operations performed: <actual operations or none>
- Next requested decision: <single consolidated decision>

Do not publish private evidence. A task result is not a gate closure or release approval.
