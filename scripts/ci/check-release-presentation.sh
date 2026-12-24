#!/usr/bin/env bash

# Checks the release presentation of one extracted candidate archive offline.
# Prints the Category constraint that its README tells consumers to install.
set -euo pipefail

if [[ "$#" -ne 2 ]]; then
    printf 'Usage: bash scripts/ci/check-release-presentation.sh <artifact-directory> <target-version>\n' >&2
    exit 2
fi

artifact="$1"
target="$2"
persistence_constraint='^1.1'
# Only a release candidate may use the @RC stability flag or be called a Release Candidate.
if [[ "$target" == *-rc.* ]]; then
    stability_flag='@RC'
    prepared_state='Prepared Release Candidate'
else
    stability_flag=''
    prepared_state='Prepared Stable Release'
fi

fail() {
    printf 'Release presentation verification failed: %s\n' "$*" >&2
    exit 1
}

changelog="$artifact/CHANGELOG.md"
readme="$artifact/README.md"
escaped_target="${target//-/--}"

headings="$(awk '/^## \[/{print; if (++headings == 2) exit}' "$changelog")"
if [[ "$headings" != "## [$target]" && "$headings" != "## [$target]"$'\n'*
    && "$headings" != "## [Unreleased]"$'\n'"## [$target]"
]]; then
    fail 'CHANGELOG must start with the undated candidate, optionally after [Unreleased].'
fi
if grep -Fq "[$target]:" "$changelog"; then
    fail 'CHANGELOG links to the unpublished exact candidate.'
fi
[[ "$(grep -Fxc "## [$target]" "$changelog")" == 1 ]] \
    || fail 'CHANGELOG repeats or omits the exact undated candidate.'
version_badge="$(grep -F '[![Version](' "$readme")" || fail 'README missing the Version badge.'
# Only the badge color may vary. The link may add the anchor of the candidate heading.
badge_prefix='[![Version](https://img.shields.io/badge/Version-v'"$escaped_target"'-'
changelog_anchor="$(printf '%s' "$target" | tr -d '.')"
badge_color="${version_badge#"$badge_prefix"}"
badge_color="${badge_color%%')]('*}"
[[ "$badge_color" =~ ^[0-9A-Za-z]+$
    && ( "$version_badge" == "$badge_prefix$badge_color"')](CHANGELOG.md)'
        || "$version_badge" == "$badge_prefix$badge_color"')](CHANGELOG.md#'"$changelog_anchor"')' )
]] || fail 'README Version badge must show the exact candidate and link to the local changelog.'
if grep -Fq '[![Install](' "$readme"; then
    fail 'README shows an Install badge for an unpublished candidate.'
fi
# Join continued lines and drop shell quotes, then compare whole commands.
# The clean probe runs this exact command, so extra arguments must fail.
install_commands="$(awk '
    { line = line $0 }
    sub(/\\$/, " ", line) { next }
    { print line; line = "" }
    END { if (line != "") print line }
' "$readme" | tr -d '\047\042' | tr -s '[:blank:]' ' ' | sed 's/^ //; s/ $//' \
    | grep -E '(^|[^[:alnum:]_])composer( -[^ ]+)* require( |$)' || true)"
case "$install_commands" in
    "composer require maatify/php-category:$target$stability_flag")
        consumer_constraint="$target$stability_flag" ;;
    "composer require maatify/php-category:$target")
        consumer_constraint="$target" ;;
    *)
        fail 'README must show exactly one Composer install command, limited to the exact Category candidate.' ;;
esac
grep -F "| \`v$target\` |" "$artifact/SECURITY.md" | grep -F "| $prepared_state |" >/dev/null \
    || fail "SECURITY does not list the exact candidate as '$prepared_state'."
# This holds until the first Stable release is published, including while it is being prepared.
grep -Fq '| Stable release lines | None |' "$artifact/SECURITY.md" \
    || fail 'SECURITY must preserve the absence of a Stable support line.'
jq -e --arg persistence "$persistence_constraint" '
    .name == "maatify/php-category" and .type == "library" and .license == "proprietary"
    and (has("version") | not)
    and (.require | (has("maatify/persistence") | not)
        and .["maatify/php-persistence"] == $persistence)
' "$artifact/composer.json" >/dev/null \
    || fail 'Composer manifest must identify the proprietary VCS-versioned library and its Persistence Stable range.'

printf '%s\n' "$consumer_constraint"
