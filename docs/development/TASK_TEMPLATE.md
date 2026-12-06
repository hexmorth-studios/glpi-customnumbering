# Task: <ID> — <title>

Status: PROPOSED (not permission to execute)
Owner approval: <explicit decision or pending>
Baseline: <branch and exact commit>
Task workspace: <approved isolated workspace identifier; sanitize for public use>

## Objective
<One clear outcome and why it matters.>

## Scope
- Allowed files/components: <paths or boundaries>
- Non-goals: <out of scope>
- Preserved invariants: <applicable requirements>

## Permissions
- Read-only discovery: <allowed boundaries>
- Local edits: <yes/no and scope>
- Test execution: <approved commands/harness, isolation and fixture requirements>
- Network/dependency installation: <denied unless explicitly permitted>
- Commit/push/merge/release/deployment: denied unless individually authorized or covered by an explicit approved batch.

## Acceptance criteria
1. <Observable result>
2. <Regression/verification evidence>
3. <Safety and scope checks>

## STOP conditions
Unexpected baseline or unrelated changes, missing isolation, scope expansion, failed safety/integrity checks, unavailable prerequisites, or need for elevated access. Report and seek direction; do not bypass controls.

## Deliverables
Focused diff, observed test report, skipped checks, residual risks and rollback approach. Use RESULT_TEMPLATE.md. No gate closure or next task without approval.
