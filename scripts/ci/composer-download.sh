#!/usr/bin/env bash

# Runs one Composer command that downloads packages. The command is repeated only
# when Composer reports a temporary download failure. Any other failure, such as a
# dependency conflict or a missing file, ends the run at once.

set -euo pipefail

if [[ "$#" -eq 0 ]]; then
    printf 'Usage: bash scripts/ci/composer-download.sh composer-command [args...]\n' >&2
    exit 2
fi

# Seconds to wait before the second and the third attempt.
read -r -a delays <<< "${CATEGORY_COMPOSER_RETRY_DELAYS:-60 240}"
if [[ "${#delays[@]}" -ne 2 || ! "${delays[0]}" =~ ^[0-9]+$ || ! "${delays[1]}" =~ ^[0-9]+$ ]]; then
    printf 'CATEGORY_COMPOSER_RETRY_DELAYS must contain two whole numbers of seconds.\n' >&2
    exit 2
fi

output="$(mktemp)"
trap 'rm -f -- "$output"' EXIT

# Composer exits with 100 for every transport error, including a permanent one
# such as 404, so the reported exception must also name a temporary cause.
is_temporary_download_failure() {
    [[ "$1" -eq 100 ]] || return 1
    # grep must read everything: with -q it stops at the first match, sed then gets
    # SIGPIPE on long output, and pipefail would report a match as a failure.
    sed -n '/^In [A-Za-z]*\.php line [0-9]*:/,$p' "$output" | grep -E \
        -e 'could not be downloaded \(HTTP/[0-9.]+ (408|429|500|502|503|504)[^0-9]' \
        -e 'curl error (6|7|16|28|55|92) while downloading' \
        -e 'curl error (35|56) while downloading .*Connection reset by peer' >/dev/null
}

for attempt in 1 2 3; do
    status=0
    # A wide terminal keeps the reported exception on one line.
    COLUMNS=4096 composer "$@" 2>&1 | tee "$output" || status="${PIPESTATUS[0]}"
    if [[ "$status" -eq 0 ]]; then
        exit 0
    fi
    if ! is_temporary_download_failure "$status"; then
        exit "$status"
    fi
    if [[ "$attempt" -eq 3 ]]; then
        printf 'Temporary download failure on attempt 3 of 3. Giving up.\n' >&2
        exit "$status"
    fi
    delay="${delays[$((attempt - 1))]}"
    printf 'Temporary download failure on attempt %s of 3. Trying again in %s seconds.\n' "$attempt" "$delay" >&2
    sleep "$delay"
done
