# Development workflow

The public contribution rules in CONTRIBUTING.md and SECURITY.md remain applicable. This guide describes the approved local-first approach; automation is being introduced and must not be represented as already operational.

| Step | Responsibility | Output |
|---|---|---|
| Define | Owner + planning assistant | Approved task with baseline and scope |
| Preflight | Developer/agent | Clean dedicated workspace and verified permissions |
| Implement | Developer/agent | Focused diff and relevant regression tests |
| Verify | Local approved harness | Observed test outcomes and limitations |
| Review | Maintainer | Consolidated review and decision |
| Integrate | Authorized maintainer | Task branch push, PR into develop; CI when available |
| Release | Authorized maintainer | Reviewed release from main, approved tag and package |

## Branches
`main` is the release baseline; `develop` is the integration baseline. Create `feature/<task>-<slug>`, `fix/<task>-<slug>`, `chore/<task>-<slug>` or `docs/<task>-<slug>` from develop. Release and urgent hotfix branches require a defined base and explicit release authority. Do not force push or delete protected branches. Branch protections and required CI are to be configured and verified separately. A single maintainer must retain the ability to review and merge without an impossible independent-approval requirement.

## Verification tiers (design, not yet implemented)
Quick: syntax and relevant standalone tests. Integration: isolated GLPI with disposable database, verified fixtures, lifecycle and relevant concurrency tests. Release: approved compatibility matrix, data preservation, installation/upgrade/uninstall/reinstall, regression, packaging and security checks. Select the tier according to risk, document skipped checks and never treat a skipped test as passed. Existing standalone scripts are retained; no test framework migration is implied.

## Public/private boundary
Public tasks, documentation and CI logs must be sanitized. Private operational records, internal hostnames/paths, credentials, customer data, historical backups and unpublished vulnerability evidence stay in separate controlled storage. Do not put private files in a public branch, PR or artifact. Use least-privilege credentials and a dedicated environment for agent execution. AGENTS.md is guidance, not a technical sandbox.
