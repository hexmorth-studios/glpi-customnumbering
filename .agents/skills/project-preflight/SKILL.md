---
name: project-preflight
description: Inspect task scope, Git baseline and workspace safety before Custom Numbering changes. Use for read-only preflight or when starting an approved local task; not for making changes or authorizing work.
---
# Project preflight
1. Read AGENTS.md and relevant contribution/security guidance. Identify the owner-approved task and permitted operations. If missing, remain read-only.
2. Inspect repository identity, branch, commit, and working tree without modifying Git state. Compare with the task baseline. Do not print raw remotes that may embed credentials.
3. Check that the task workspace is separate from protected runtime mounts and that permissions, test fixtures and environment are approved. Inspect only allowed metadata. Do not inspect secret files or connect to databases to establish this.
4. Identify relevant files and tests; note missing tools or prerequisites. Do not install tools, create resources, or execute tests as part of preflight.
5. Return PASS, PASS — QUALIFIED or STOP with observed evidence and blockers. STOP on unexpected baseline, unapproved access or safety uncertainty. A preflight result is not permission to proceed outside the task.
