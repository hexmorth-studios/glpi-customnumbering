---
name: test-and-verify
description: Select and run authorized Custom Numbering verification checks in an approved isolated environment and report evidence. Use for validating a focused change; not for provisioning infrastructure, releasing software or running against shared databases.
---
# Test and verify
1. Read AGENTS.md, approved task and relevant test scripts. Confirm preflight passed and test permissions are explicit. Confirm the approved harness targets only disposable isolated resources; otherwise report NOT RUN or STOP.
2. Select risk-based checks: syntax and focused standalone tests first; integration, concurrency and lifecycle tests when required by the scope. Read prerequisites; never discover tests by executing every PHP file or invoking workers without their harness.
3. Use only the approved runner or explicit commands. Do not create containers, modify database fixtures, install dependencies or escalate privileges unless the approved task permits those operations within the isolated environment.
4. Capture actual commands, exit statuses, assertions and relevant sanitized output. Investigate failures within scope, rerun appropriate checks after any authorized fix. Stop on safety failure or scope expansion; retain failure evidence.
5. Report using docs/development/RESULT_TEMPLATE.md. Do not fabricate success, omit failed tests or claim untested compatibility. Do not push, merge, release, deploy or close a gate.
