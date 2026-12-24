#!/usr/bin/env bash

# Runs composer-download.sh with the real Composer against a local package server
# that fails on purpose.

set -euo pipefail

download_script="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)/composer-download.sh"
fixture="$(mktemp -d)"
server_pid=''
cleanup() {
    if [[ -n "$server_pid" ]]; then
        kill "$server_pid" 2>/dev/null || true
        wait "$server_pid" 2>/dev/null || true
    fi
    rm -rf -- "$fixture"
}
trap cleanup EXIT

free_port() {
    php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); echo explode(":", stream_socket_get_name($s, false))[1];'
}
port="$(free_port)"
closed_port="$(free_port)"
while [[ "$closed_port" == "$port" ]]; do
    closed_port="$(free_port)"
done

mkdir "$fixture/package"
printf '{"name": "fixture/package"}\n' > "$fixture/package/composer.json"
tar -cf "$fixture/package.tar" -C "$fixture/package" composer.json

cat > "$fixture/router.php" <<'PHP'
<?php
// /<failures>/<status>/package.tar answers with <status> for the first <failures> requests.
[, $failures, $status] = explode('/', $_SERVER['REQUEST_URI']) + [1 => '0', 2 => '200'];
$counter = __DIR__ . '/requests';
$requests = (int) @file_get_contents($counter) + 1;
file_put_contents($counter, (string) $requests);
if ($requests <= (int) $failures) {
    http_response_code((int) $status);
    return;
}
readfile(__DIR__ . '/package.tar');
PHP
php -S "127.0.0.1:$port" "$fixture/router.php" >"$fixture/server.log" 2>&1 &
server_pid=$!
for _ in $(seq 1 50); do
    if php -r 'exit(@fsockopen("127.0.0.1", (int) $argv[1]) ? 0 : 1);' "$port"; then
        break
    fi
    sleep 0.1
done

export COMPOSER_HOME="$fixture/home" COMPOSER_CACHE_DIR=/dev/null CATEGORY_COMPOSER_RETRY_DELAYS='0 0'

# expect_result <description> <expected status> <expected attempts> <dist URL> [<constraint>]
expect_result() {
    local description="$1" expected_status="$2" expected_attempts="$3" dist="$4" constraint="${5:-1.0.0}"
    local output status=0 attempts installed=no expected_installed=no project="$fixture/project"
    rm -rf -- "$project" "$fixture/requests"
    mkdir "$project"
    php -r 'echo json_encode([
        "repositories" => [
            ["type" => "package", "package" => [
                "name" => "fixture/package", "version" => "1.0.0",
                "dist" => ["type" => "tar", "url" => $argv[1]],
            ]],
            ["packagist.org" => false],
        ],
        "require" => ["fixture/package" => $argv[2]],
        "config" => ["secure-http" => false],
    ], JSON_THROW_ON_ERROR);' "$dist" "$constraint" > "$project/composer.json"

    output="$(bash "$download_script" --working-dir="$project" update --no-interaction --prefer-dist --no-progress 2>&1)" || status=$?
    attempts=$((1 + $(grep -c 'Trying again in' <<< "$output" || true)))
    [[ ! -f "$project/vendor/fixture/package/composer.json" ]] || installed=yes
    [[ "$expected_status" -ne 0 ]] || expected_installed=yes

    if [[ "$status" != "$expected_status" || "$attempts" != "$expected_attempts" || "$installed" != "$expected_installed" ]]; then
        printf 'FAIL %s (status %s, attempts %s, installed %s)\n%s\n' "$description" "$status" "$attempts" "$installed" "$output" >&2
        exit 1
    fi
    printf 'PASS %s\n' "$description"
}

server="http://127.0.0.1:$port"
expect_result 'a working download runs once' 0 1 "$server/0/200/package.tar"
expect_result 'one HTTP 429 is followed by a successful attempt' 0 2 "$server/1/429/package.tar"
expect_result 'two HTTP 429 answers are followed by a successful attempt' 0 3 "$server/2/429/package.tar"
expect_result 'a lasting HTTP 429 fails after three attempts' 100 3 "$server/999/429/package.tar"
expect_result 'a lasting HTTP 503 fails after three attempts' 100 3 "$server/999/503/package.tar"
expect_result 'a refused connection fails after three attempts' 100 3 "http://127.0.0.1:$closed_port/package.tar"
expect_result 'a missing file fails without another attempt' 100 1 "$server/999/404/package.tar"
expect_result 'a dependency conflict fails without another attempt' 2 1 "$server/0/200/package.tar" '2.0.0'

# A long diagnostic tail must not change how the reported exception is classified.
# A substitute Composer prints the tail, because the real one cannot be made to.
mkdir "$fixture/bin"
cat > "$fixture/bin/composer" <<'SH'
#!/usr/bin/env bash
printf 'call\n' >> "$FIXTURE_CALLS"
if [[ "$(grep -c '' "$FIXTURE_CALLS")" -gt "$FIXTURE_FAILURES" ]]; then
    exit 0
fi
printf 'In CurlDownloader.php line 1027:\n  The "x" file could not be downloaded (HTTP/2 %s )\n' "$FIXTURE_STATUS"
seq 1 100000
exit 100
SH
chmod +x "$fixture/bin/composer"

# expect_long_output <description> <expected status> <expected calls> <failures> <HTTP status>
expect_long_output() {
    local description="$1" expected_status="$2" expected_calls="$3" status=0 calls
    rm -f -- "$fixture/calls"
    PATH="$fixture/bin:$PATH" FIXTURE_CALLS="$fixture/calls" FIXTURE_FAILURES="$4" FIXTURE_STATUS="$5" \
        bash "$download_script" update >"$fixture/long-output" 2>&1 || status=$?
    calls="$(grep -c '' "$fixture/calls")"
    if [[ "$status" != "$expected_status" || "$calls" != "$expected_calls" ]]; then
        printf 'FAIL %s (status %s, calls %s)\n' "$description" "$status" "$calls" >&2
        exit 1
    fi
    printf 'PASS %s\n' "$description"
}
expect_long_output 'long output after HTTP 429 is followed by a successful attempt' 0 2 1 429
expect_long_output 'long output after a lasting HTTP 429 fails after three attempts' 100 3 999 429
expect_long_output 'long output after a missing file fails without another attempt' 100 1 999 404
