# Development workflow

The public contribution rules in CONTRIBUTING.md and SECURITY.md remain applicable. The quick suite runs locally and in CI. Report integration and release checks according to the evidence for each task.

## v1.0 documents

Use the [product requirements](../product/REQUIREMENTS.md), [architecture](ARCHITECTURE.md), and [security model](SECURITY_MODEL.md) as the approved design. The [roadmap](ROADMAP.md) records dependencies, the [decision register](DECISIONS.md) records owner decisions, and the [task register](TASKS.md) records separate authorisation for each milestone. Follow the [deployment and recovery requirements](DEPLOYMENT.md) for any authorised rollout. A check passing in one scope does not authorise the next milestone.

For UI tasks, use the [visual specification and approved concept](../product/UI_DESIGN.md) and report evidence against the [visual acceptance checklist](UI_ACCEPTANCE.md).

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

Use Git and GitHub CLI for routine branch, diff, pull request and check-status operations. Once authorised, automate the specific commit, push, pull request or merge within that approval. The owner's external `integrate-dev.sh` may be used for authorised integration. The external `deploy-dev.sh` is for authorised code deployments and requires the separate migration procedure for schema changes. [Deployment and recovery](DEPLOYMENT.md)

## Verification tiers
Quick: syntax and relevant standalone tests. Integration: isolated GLPI with disposable database, verified fixtures, lifecycle and relevant concurrency tests. Release: approved compatibility matrix, data preservation, installation/upgrade/uninstall/reinstall, regression, packaging and security checks. Select the tier according to risk, document skipped checks and never treat a skipped test as passed. Existing standalone scripts are retained; no test framework migration is implied.

Use the [test matrix](TEST_MATRIX.md) for coverage and the [result template](RESULT_TEMPLATE.md) for evidence. Close each implementation milestone with automated results and manual browser instructions where applicable.

## Installable package

For an authorised release, export the reviewed commit with `git archive --format=tar.gz --prefix=customnumbering/ <approved-release-commit>`. The root allowlist in `.gitattributes` limits the export to runtime paths and accompanying notices. Build the installable package from that export. Verify the archive inventory before publishing. The quick-checks workflow compares the Git archive against the tracked runtime and notice files, so it detects an omitted runtime file or an unexpected file such as a fixture.

## Public/private boundary
Public tasks, documentation and CI logs must be sanitized. Private operational records, internal hostnames/paths, credentials, customer data, historical backups and unpublished vulnerability evidence stay in separate controlled storage. Do not put private files in a public branch, PR or artifact. Use least-privilege credentials and a dedicated environment for agent execution. AGENTS.md is guidance, not a technical sandbox.
