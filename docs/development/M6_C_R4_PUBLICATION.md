# M6-C-R4 publication handoff

The published verification candidate was based on `d5dd98bfd3a4ef99b89d86467b92eb1f02fecca2` on `release/v1.0.0-preparation`. Its internal version is `0.9.0-alpha.2` and its database schema is 2. The [compatibility matrix](TEST_MATRIX.md#m6-c-r4-dedicated-github-verification) records the owner-accepted hosted results and deferred native-only Firefox comparison. The commands below document the original publication handoff.

## Hosted verification

The [workflow](../../.github/workflows/compatibility-checks.yml) runs only on pushes to `verification/m6-c-r4`. Each run checks out and reports the triggering commit. Ubuntu 24.04 x64 public runners provide four vCPUs, 16 GB RAM, 14 GB SSD, Docker, Google Chrome with ChromeDriver and Firefox with Geckodriver. The job has a 25-minute deadline. The GLPI container has two CPUs, 2 GiB RAM and 256 PIDs. MariaDB has one CPU, 1 GiB RAM, 128 PIDs and a 128 MiB InnoDB buffer. [GitHub runner specifications](https://docs.github.com/en/actions/how-tos/write-workflows/choose-where-workflows-run/choose-the-runner-for-a-job) · [Ubuntu 24.04 runner inventory](https://github.com/actions/runner-images/blob/main/images/ubuntu/Ubuntu2404-Readme.md)

| Official image | Published index | Pinned Linux amd64 manifest |
|---|---|---|
| `ghcr.io/glpi-project/glpi:12.0.3` | `sha256:365ab3517044621040e2975cfdea4ee92261d1f093cc0317ec606b03d10253a9` | `sha256:0a23fce13868d11ed0db28f5b82a1d5465b6206b46d2727b5c2b4ac0aa30de9a` |
| `docker.io/library/mariadb:11.8.10` | `sha256:f9c8e1499321d4fef75cd16828bfa6e64a108710ab50c27a27e27812f22afc24` | `sha256:18a884978dccdcf201eafc7a38d0ca86fec6d37000abf68da951337e1abb4529` |

Checkout uses the same verified immutable commit as the quick workflow, with read-only contents access and credential persistence disabled. The containers use a job-specific bridge, a private database, fresh volumes and synthetic random credentials. Only GLPI and WebDriver have runner-loopback endpoints. The Chromium test verifies its sandbox before accepting results. Raw service logs, browser profiles, credentials and database state stay on the ephemeral runner. The public log contains test dispositions, browser versions, the candidate SHA, image digests and diagnostic counts. Cleanup targets only resources labelled with the current run ID and attempt. [Official GLPI images](https://github.com/glpi-project/docker-images) · [Official MariaDB image](https://hub.docker.com/_/mariadb)

## Exact publication inventory and commands

Run after reviewing the candidate and confirming the dedicated verification ref is available. The explicit staging list is the proposed publication inventory, including the preserved M6 changes. The push uses a dedicated ref and the workflow reads its commit directly.

```bash
set -e
git status --short --untracked-files=all
git diff --check
git diff --cached --quiet
test "$(git branch --show-current)" = release/v1.0.0-preparation
test "$(git rev-parse HEAD)" = d5dd98bfd3a4ef99b89d86467b92eb1f02fecca2
git switch -c verification/m6-c-r4
git add -- \
  .github/workflows/compatibility-checks.yml \
  CHANGELOG.md \
  README.md \
  docs/development/DECISIONS.md \
  docs/development/DEPLOYMENT.md \
  docs/development/M6_C_R4_PUBLICATION.md \
  docs/development/ROADMAP.md \
  docs/development/SECURITY_MODEL.md \
  docs/development/TASKS.md \
  docs/development/TEST_MATRIX.md \
  docs/product/REQUIREMENTS.md \
  hook.php \
  setup.php \
  src/AdminAccess.php \
  src/AdminPage.php \
  src/AuditLog.php \
  src/BulkReset.php \
  src/ConfigurationStore.php \
  src/HistoricalWorker.php \
  src/StorageMigration.php \
  src/TransactionState.php \
  tests/AdminAccessValidityIntegrationTest.php \
  tests/ConfigurationPageTest.php \
  tests/ResetReclassifiedIntegrationTest.php \
  tests/fixtures/m4/http-checks.py \
  tests/fixtures/m6b/MeasuredDatabase.php \
  tests/fixtures/m6b/http-checks.py \
  tests/fixtures/m6b/reset-limit.php \
  tests/fixtures/m6b/workload.php \
  tests/fixtures/m6c/browser.py \
  tests/fixtures/m6c/db-session.php \
  tests/fixtures/m6c/docker-http.py \
  tests/fixtures/m6c/docker-state.php \
  tests/fixtures/m6c/github-compatibility.sh \
  tests/fixtures/m6c/version-boundaries.php
git diff --cached --check
git diff --cached --stat
git diff --cached --name-status
```

Review the staged candidate before creating the verification commit. Run the next block on the dedicated verification branch.

```bash
set -e
test "$(git branch --show-current)" = verification/m6-c-r4
git commit -m "Prepare M6 compatibility verification candidate"
git push -u origin HEAD:refs/heads/verification/m6-c-r4
gh run list --branch verification/m6-c-r4 --event push --limit 5
# Use the run ID shown above and compare its head SHA to git rev-parse HEAD.
gh run watch RUN_ID --exit-status
```

The remote result is reviewed against the exact committed SHA before any beta version decision. M6-D requires separate owner authorisation.
