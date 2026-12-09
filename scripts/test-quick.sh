#!/usr/bin/env bash
# Quick checks only; run in an approved isolated PHP environment.
set -euo pipefail
cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
for tool in git php timeout mktemp tar sed sort diff; do
  command -v "$tool" >/dev/null || { echo "STOP: $tool not available." >&2; exit 1; }
done
php -v | sed -n '1p'
# Lint does not execute the integration scripts or workers.
inventory=$(mktemp)
trap 'rm -f -- "$inventory"' EXIT
if ! git ls-files -z -- '*.php' > "$inventory"; then
  echo 'STOP: Git PHP inventory failed.' >&2; exit 1
fi
mapfile -d '' files < "$inventory"
(( ${#files[@]} > 0 )) || { echo 'STOP: No tracked PHP files.' >&2; exit 1; }
for f in "${files[@]}"; do
  [[ -f "$f" && ! -L "$f" ]] || { echo "STOP: Unexpected file: $f" >&2; exit 1; }
  timeout --kill-after=5s 30s php -l "./$f"
done
printf 'PASS: PHP syntax (%s tracked files)\n' "${#files[@]}"
tests=(
  ConfigurationConflictPolicyTest
  ConfigurationLockPolicyTest
  ConfigurationPageTest
  ConfigurationValidatorTest
  CounterPolicyTest
  OperationIntentTest
  ReferenceEligibilityPolicyTest
  ReferenceFormatterTest
  TicketColumnLabelTest
  TicketHeadingReferenceTest
)
for name in "${tests[@]}"; do
  f="tests/$name.php"
  [[ -f "$f" && ! -L "$f" ]] || { echo "STOP: Missing or unsafe test: $f" >&2; exit 1; }
  git ls-files --error-unmatch -- "$f" >/dev/null || { echo "STOP: Untracked test: $f" >&2; exit 1; }
  printf '\n=== %s ===\n' "$name"
  timeout --kill-after=5s 60s php -f "./$f"
  printf 'PASS: %s (exit 0)\n' "$name"
done
printf '\nQUICK PASS: %s/%s standalone scripts.\n' "${#tests[@]}" "${#tests[@]}"
expected_package=$(git ls-files -- front public src templates hook.php setup.php CHANGELOG.md CONTRIBUTING.md LICENSE README.md SECURITY.md |
  sed 's|^|customnumbering/|' | LC_ALL=C sort)
archive_package=$(git archive --prefix=customnumbering/ HEAD |
  tar -tf - | sed '/\/$/d' | LC_ALL=C sort)
diff -u <(printf '%s\n' "$expected_package") <(printf '%s\n' "$archive_package")
echo 'PASS: Installable archive matches allowlisted package files.'
echo 'NOT RUN: GLPI runtime, database integration, fixture, concurrency, lifecycle, browser and compatibility checks.'
