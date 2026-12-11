#!/usr/bin/env bash
# SPDX-License-Identifier: GPL-3.0-or-later
set -euo pipefail

if (( EUID == 0 )) || [[ ${GITHUB_ACTIONS:-} != true || ${RUNNER_ENVIRONMENT:-} != github-hosted ||
      ${RUNNER_OS:-} != Linux || ${RUNNER_ARCH:-} != X64 ||
      ${GITHUB_REPOSITORY:-} != hexmorth-studios/glpi-customnumbering ||
      ${GITHUB_REF:-} != refs/heads/verification/m6-c-r4 ||
      ! ${GITHUB_RUN_ID:-} =~ ^[0-9]+$ || ! ${GITHUB_RUN_ATTEMPT:-} =~ ^[0-9]+$ || ! -d ${RUNNER_TEMP:-} ]]; then
    echo 'This fixture runs only on the approved GitHub-hosted verification branch.' >&2
    exit 1
fi

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../../.."
fixture=tests/fixtures/m6c
suffix="cn-m6c-$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
CN_COMPAT_DIR="$RUNNER_TEMP/$suffix"
network="$suffix"
app="$suffix-glpi"
database="$suffix-db"
owner="org.hexmorth.customnumbering.fixture=$suffix"
glpi_image=ghcr.io/glpi-project/glpi@sha256:0a23fce13868d11ed0db28f5b82a1d5465b6206b46d2727b5c2b4ac0aa30de9a
db_image=docker.io/library/mariadb@sha256:18a884978dccdcf201eafc7a38d0ca86fec6d37000abf68da951337e1abb4529
driver_pid=

cleanup() {
    local failures=0 container resource
    if [[ -n $driver_pid ]]; then
        kill "$driver_pid" 2>/dev/null || true
        wait "$driver_pid" 2>/dev/null || true
    fi
    if ! resource=$(docker ps -aq --filter "label=$owner"); then
        failures=1
    else
        for container in $resource; do
            docker rm -fv "$container" >/dev/null 2>&1 || failures=1
        done
    fi
    if ! resource=$(docker network ls -q --filter "label=$owner"); then
        failures=1
    elif [[ -n $resource ]]; then
        docker network rm "$resource" >/dev/null 2>&1 || failures=1
    fi
    rm -rf -- "$CN_COMPAT_DIR"
    if (( failures )); then
        echo 'Fixture cleanup reported a Docker error.' >&2
        return 1
    fi
}

case ${1:-} in
    cleanup) cleanup; exit ;;
    run) ;;
    *) exit 2 ;;
esac

umask 077
mkdir -- "$CN_COMPAT_DIR"
phase=initialization
finish() {
    local status=$?
    if (( status )); then
        printf 'FAIL: %s (exit %s)\n' "$phase" "$status" >&2
    fi
    cleanup || status=1
    exit "$status"
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

wait_for() {
    local attempts=$1 i
    shift
    for ((i=0; i<attempts; ++i)); do
        if "$@" >/dev/null 2>&1; then return 0; fi
        sleep 1
    done
    return 1
}

state() {
    docker exec -i -e GLPI_CUSTOMNUMBERING_M6C_DOCKER=ALLOW_GITHUB_DISPOSABLE "$app" \
        php /tmp/cn-m6c-state.php "$1" 2>> "$CN_COMPAT_DIR/fixture.log"
}

console() {
    docker exec "$app" php bin/console "$@" --no-interaction >> "$CN_COMPAT_DIR/fixture.log" 2>&1
}

http() {
    local status=0
    timeout 100s python3 "$fixture/docker-http.py" "$1" --port "$web_port" \
        --passwords "$CN_COMPAT_DIR/passwords.json" > "$CN_COMPAT_DIR/http.log" 2>&1 || status=$?
    sed -n '/^PASS: /p' "$CN_COMPAT_DIR/http.log"
    return "$status"
}

stop_driver() {
    kill "$driver_pid" 2>/dev/null || true
    wait "$driver_pid" 2>/dev/null || true
    driver_pid=
}

browser() {
    local engine=$1 binary=$2 driver=$3 theme=$4 section=$5 label=$6
    local port=19446 status=0 profile="$CN_COMPAT_DIR/$label" driver_log="$CN_COMPAT_DIR/$label-driver.log"
    mkdir -- "$profile"
    if [[ $engine == firefox ]]; then
        "$driver" --host 127.0.0.1 --port "$port" --profile-root "$profile" > "$driver_log" 2>&1 &
    else
        "$driver" --port="$port" > "$driver_log" 2>&1 &
    fi
    driver_pid=$!
    if wait_for 10 curl --noproxy '*' --fail --silent --max-time 2 "http://127.0.0.1:$port/status" &&
        ss -H -ltn "sport = :$port" | awk '$4 !~ /^(127[.]0[.]0[.]1|\[::1\]|::1):[0-9]+$/ {bad=1} END {exit (bad || !NR)}'; then
        timeout 120s python3 "$fixture/browser.py" "$engine" --driver-port "$port" --port "$web_port" \
            --binary "$binary" --passwords "$CN_COMPAT_DIR/passwords.json" --profile-root "$profile/user" \
            --theme "$theme" --section "$section" > "$CN_COMPAT_DIR/browser.log" 2>&1 || status=$?
        sed -nE '/^PASS: |^(chrome|firefox) [0-9.]+$|^Chromium console: /p' "$CN_COMPAT_DIR/browser.log"
    else
        status=1
    fi
    stop_driver
    if [[ $engine == firefox ]]; then
        local count
        count=$(grep -cE 'JavaScript error: .*displaypreference\.form\.php.*sortable is not defined' "$driver_log" || true)
        printf 'Firefox %s native preference sortable errors: %s\n' "$label" "$count"
    fi
    return "$status"
}

phase='runner and immutable images'
[[ $(git rev-parse HEAD) == "$GITHUB_SHA" ]]
printf 'Candidate %s on %s %s (%s)\n' "$GITHUB_SHA" "${ImageOS:-Ubuntu}" "${ImageVersion:-unknown}" "$(uname -m)"
docker version --format 'Docker server {{.Server.Version}}'
bash scripts/test-quick.sh > "$CN_COMPAT_DIR/quick.log" 2>&1
sed -n '/^QUICK PASS:/p' "$CN_COMPAT_DIR/quick.log"
for image in "$glpi_image" "$db_image"; do
    timeout 180s docker pull --platform linux/amd64 "$image" > "$CN_COMPAT_DIR/pull.log" 2>&1
    printf 'Verified pulled image: %s\n' "$image"
done

phase='disposable credentials and official GLPI startup'
python3 - "$CN_COMPAT_DIR" <<'PY'
from pathlib import Path
import json
import secrets
import sys

root = Path(sys.argv[1])
root_password, db_password, admin, observer = (secrets.token_hex(24) for _ in range(4))
(root / 'database.env').write_text(
    f'MARIADB_DATABASE=cn_m6c_github\nMARIADB_USER=cn_fixture\nMARIADB_ROOT_PASSWORD={root_password}\n'
    f'MARIADB_ROOT_HOST=localhost\nMARIADB_PASSWORD={db_password}\n')
(root / 'glpi.env').write_text(
    f'GLPI_DB_HOST=db\nGLPI_DB_PORT=3306\nGLPI_DB_NAME=cn_m6c_github\nGLPI_DB_USER=cn_fixture\nGLPI_DB_PASSWORD={db_password}\n'
    'GLPI_SKIP_AUTOUPDATE=true\nGLPI_CRONTAB_ENABLED=0\n')
(root / 'passwords.json').write_text(json.dumps(dict(admin=admin, observer=observer)))
PY

docker network create --driver bridge --label "$owner" "$network" >/dev/null
docker run -d --name "$database" --label "$owner" --network "$network" --network-alias db \
    --memory 1g --cpus 1 --pids-limit 128 --log-opt max-size=5m --log-opt max-file=1 \
    --env-file "$CN_COMPAT_DIR/database.env" "$db_image" \
    --innodb-buffer-pool-size=128M --max-connections=24 --innodb-lock-wait-timeout=30 >/dev/null
wait_for 80 docker exec "$database" healthcheck.sh --connect --innodb_initialized

# Docker copies the package as root. Extract readable runtime files inside the private staging directory.
(umask 022; git archive --prefix=customnumbering/ HEAD | tar -xf - -C "$CN_COMPAT_DIR")
docker create --name "$app" --label "$owner" --network "$network" --publish 127.0.0.1::80 \
    --memory 2g --cpus 2 --pids-limit 256 --log-opt max-size=8m --log-opt max-file=1 \
    --env-file "$CN_COMPAT_DIR/glpi.env" "$glpi_image" >/dev/null
# Copy the committed installable archive and the test helper into the disposable filesystem.
docker cp "$CN_COMPAT_DIR/customnumbering" "$app":/var/www/glpi/plugins/
docker cp "$fixture/docker-state.php" "$app":/tmp/cn-m6c-state.php
docker start "$app" >/dev/null
rm -f -- "$CN_COMPAT_DIR/database.env" "$CN_COMPAT_DIR/glpi.env"
binding=$(docker port "$app" 80/tcp)
[[ $binding =~ ^127\.0\.0\.1:([0-9]+)$ ]]
web_port=${BASH_REMATCH[1]}
wait_for 80 curl --noproxy '*' --fail --silent --max-time 2 "http://127.0.0.1:$web_port/"
docker exec "$app" php -r 'echo "Official GLPI image PHP ",PHP_VERSION,PHP_EOL;'

phase='container user can read the plugin and fixture files'
docker exec "$app" sh -c \
    'test -r /var/www/glpi/plugins/customnumbering/setup.php && test -r /tmp/cn-m6c-state.php' >/dev/null 2>&1
phase='native plugin installation'
console plugin:install customnumbering --username=glpi
phase='native plugin activation'
console plugin:activate customnumbering
phase='synthetic fixture seed'
state seed < "$CN_COMPAT_DIR/passwords.json"
phase='synthetic fixture guard'
docker exec "$app" php /tmp/cn-m6c-state.php >/dev/null 2>&1 && {
    echo 'Expected unguarded fixture call to be rejected.' >&2
    exit 1
}

phase='native reference display, web operations and unattended CLI processing'
state light
http display
http operations
# Run the documented cron entry point without a browser session or force flag.
docker exec "$app" php front/cron.php HistoricalNumbering >> "$CN_COMPAT_DIR/fixture.log" 2>&1
state integrity

phase='official Docker reset ceiling and no-write reconciliation'
state boundary
before=$(state snapshot)
http boundary
[[ $(state snapshot) == "$before" ]]
echo 'PASS: Oversized selected and combined HTTP attempts preserved protected tables'

phase='secure Chromium and native Firefox comparison'
chrome=$(command -v google-chrome)
chromedriver="$(realpath -- "$CHROMEWEBDRIVER/chromedriver")"
firefox=$(command -v firefox)
geckodriver="$(realpath -- "$GECKOWEBDRIVER/geckodriver")"
"$chrome" --version
"$chromedriver" --version
"$firefox" --version 2>/dev/null
"$geckodriver" --version | sed -n '1p'
browser_failures=0
for theme in light dark; do
    state "$theme"
    if ! browser chrome "$chrome" "$chromedriver" "$theme" all "chromium-$theme"; then
        printf 'FAIL: Sandbox-enabled Chromium %s test\n' "$theme" >&2
        browser_failures=1
    fi
done
state light
if ! browser firefox "$firefox" "$geckodriver" light sorting plugin-enabled; then
    echo 'FAIL: Firefox plugin-enabled comparison' >&2
    browser_failures=1
fi
console plugin:deactivate customnumbering
state native
if ! browser firefox "$firefox" "$geckodriver" light native-preferences plugin-disabled; then
    echo 'FAIL: Firefox native-only comparison' >&2
    browser_failures=1
fi
console plugin:activate customnumbering
(( browser_failures == 0 ))
echo 'PASS: Combined candidate, official Docker and sandbox-enabled Chromium'
