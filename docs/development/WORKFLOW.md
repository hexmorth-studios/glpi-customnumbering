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

For an authorised release, export the reviewed commit with `git -c tar.umask=0022 archive --format=tar.gz --prefix=customnumbering/ "$approved_release_commit"`. The explicit mask produces directories with mode 0755 and regular files with mode 0644. The root allowlist in `.gitattributes` limits the export to runtime paths and accompanying notices. Build the installable package from that export. Verify the archive inventory before publishing. The quick-checks workflow compares the Git archive against the tracked runtime and notice files, so it detects an omitted runtime file or an unexpected file such as a fixture.

## Proposed stable v1.0.0 publication

Stable approval and publication are separate owner decisions. Once authorised, set the stable version in `setup.php` and the applicable release notes, review the stable commit, and use that commit for the tag and package. Keep schema 2 and the declared GLPI range from 12.0.0 inclusive to 13.0.0 exclusive.

Proposed release notes for GitHub

- First stable Custom Numbering release for the GLPI 12 major series. Use the latest security-patched GLPI 12 release. Configure independent Incident, Request, Change and Problem references and manage them through native Configuration, Operations and Audit Logs.
- Preview and schedule historical numbering, start a new series, or use password-confirmed atomic Reset Numbering. Reset supports up to 9,500 eligible mappings, including the combined scope. Use a maintenance window.
- Upgrades retain existing GLPI IDs and preserve numbering state. Native uninstall retains numbering data. Follow the verified backup and upgrade procedure.
- The runtime matrix records exact qualified combinations. The native-only Firefox comparison failed and remains deferred.

Use tag `v1.0.0` and assets `glpi-customnumbering-1.0.0.tar.gz` and `SHA256SUMS`. Export the approved commit with the inventory above. Verify the extracted `customnumbering/` root, file modes, license, version metadata and native installation. Calculate and verify the checksum beside the package.

```bash
sha256sum glpi-customnumbering-1.0.0.tar.gz > SHA256SUMS
sha256sum -c SHA256SUMS
```

After approval for the tag and its push, verify the remote tag points to the reviewed commit. When authorised to prepare the GitHub release, use the approved notes file and attach both assets to a draft.

```bash
gh release create v1.0.0 --verify-tag --draft --title "Custom Numbering v1.0.0" \
  --notes-file release-notes.md glpi-customnumbering-1.0.0.tar.gz SHA256SUMS
```

Review the draft and verify the two downloaded assets. Publish only under separate owner authorisation.

### Marketplace readiness

The package uses the required `customnumbering/` technical name. Catalog submission requires a publicly accessible raw XML descriptor with key `customnumbering`, the published download URL and a Composer-compatible GLPI constraint such as `>=12.0.0 <13.0.0`. After catalog approval, Marketplace availability requires separate review by the GLPI team. Its current guidance requires GLPI coding standards, framework database APIs, Twig and front-end permission enforcement. The existing production SQL and template paths need review against those criteria before Marketplace submission. [GLPI catalog and Marketplace requirements](https://glpi-developer-documentation.readthedocs.io/en/latest/plugins/tutorial.html#marketplace)

## Public/private boundary
Public tasks, documentation and CI logs must be sanitized. Private operational records, internal hostnames/paths, credentials, customer data, historical backups and unpublished vulnerability evidence stay in separate controlled storage. Do not put private files in a public branch, PR or artifact. Use least-privilege credentials and a dedicated environment for agent execution. AGENTS.md is guidance, not a technical sandbox.
