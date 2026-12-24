#!/usr/bin/env bash

# Compare a published Category version, as Composer delivers it, with its release-qualified commit.

set -euo pipefail

package=maatify/php-category
repository_url=https://github.com/Maatify-ltd/php-category.git
archive_url=https://api.github.com/repos/Maatify-ltd/php-category/zipball
registry_url=https://repo.packagist.org/p2/maatify/php-category.json

# The required distribution content, as in check-package-archives.sh.
required_paths=(
    CATEGORY_PACKAGE_REFERENCE.md
    CHANGELOG.md
    CODE_OF_CONDUCT.md
    CONTRIBUTING.md
    LICENSE
    README.md
    SECURITY.md
    composer.json
    docs/decisions
    docs/guides
    examples
    llms.txt
    schema
    src
)
required_files=(
    docs/decisions/DECISIONS_INDEX.md
    docs/guides/PACKAGE_ARCHIVE_VERIFICATION.md
    docs/guides/USAGE_GUIDE.md
    examples/README.md
    examples/category-workflow.php
    schema/category.sql
)
# Files that only govern the development of this repository.
governance_paths=(.agents .claude AGENTS.md docs/php-engineering-standards)

usage() {
    printf 'Usage: %s <version-tag> <qualified-commit> <evidence-directory> [<dependency> <exact-constraint> <commit>]\n' "$0" >&2
    exit 2
}

[[ $# == 3 || $# == 6 ]] || usage
version="$1"
commit="$2"
[[ "$version" =~ ^v[0-9]+\.[0-9]+\.[0-9]+(-rc\.[0-9]+)?$ && "$commit" =~ ^[0-9a-f]{40}$ ]] || usage
dependency="${4:-}"
dependency_constraint="${5:-}"
dependency_commit="${6:-}"

# Causes: channel, content, or undetermined.
not_pass() {
    trap - EXIT
    printf 'Published Artifact Verification: NOT PASS\nCause: %s\n%s\n' "$1" "$2" >&2
    exit 1
}
availability_in_doubt() {
    printf 'Publication State: RE-VERIFY\n' >&2
    not_pass "$1" "$2"
}

# Report any other failure before the audit as a verification that did not finish.
trap 'not_pass undetermined "The verification stopped before it finished, with exit status $?."' EXIT

evidence=$(cd "$3" 2>/dev/null && pwd -P) || not_pass undetermined "The qualification evidence directory is missing: $3"
workspace=$(mktemp -d)
mkdir "$workspace"/{project,home,composer,cache,tmp,expected}
printf 'Verification workspace: %s\n' "$workspace"

clean_run() {
    env -i PATH="$PATH" HOME="$workspace/home" TMPDIR="$workspace/tmp" \
        COMPOSER_HOME="$workspace/composer" COMPOSER_CACHE_DIR="$workspace/cache" "$@"
}
verify_composer() {
    clean_run composer --no-interaction --no-plugins --no-scripts "$@"
}

# List every entry with its type, so that a link cannot stand in for a file.
list_entries() (
    cd "$1"
    {
        find . -type d | sed 's/^/directory /'
        find . -type f | sed 's/^/file /'
        find . ! -type d ! -type f | sed 's/^/other /'
    } | LC_ALL=C sort
)
hash_files() (
    cd "$1"
    find . -type f -exec shasum -a 256 {} + | LC_ALL=C sort
)

# jq reads a sequence of documents and keeps the last of two equal keys. Accept neither.
unambiguous_json() {
    local paths
    paths=$(jq --stream -c 'if length == 2 then .[0] else .[0][:-1] end' "$1") \
        && [[ -n "$paths" && -z "$(LC_ALL=C sort <<< "$paths" | uniq -d)" ]]
}

# 1. Bind the retained qualification evidence to the exact version and commit.
for file in qualification.json git.sha256 composer.sha256; do
    [[ -s "$evidence/$file" ]] || not_pass undetermined "Missing qualification evidence: $file"
done
unambiguous_json "$evidence/qualification.json" \
    || not_pass undetermined 'The qualification evidence is not one unambiguous JSON document.'
jq -e --arg version "$version" --arg commit "$commit" '
    .version == $version and .commit == $commit and .acceptance.result == "PASS"
        and (.acceptance.reference | type == "string" and length > 0)
' "$evidence/qualification.json" > /dev/null \
    || not_pass undetermined "The qualification evidence does not record an accepted $version at $commit."

# 2. Build the qualified representation of the GitHub archive before any installation.
clean_run git clone --quiet --no-checkout "$repository_url" "$workspace/repository" \
    || not_pass undetermined 'The repository could not be read.'
tagged=$(clean_run git -C "$workspace/repository" rev-parse --verify --quiet "refs/tags/$version^{commit}") \
    || not_pass undetermined "The tag $version is missing."
[[ "$tagged" == "$commit" ]] || not_pass undetermined "The tag $version points to $tagged instead of the qualified commit."
clean_run git -C "$workspace/repository" archive --output="$workspace/expected.tar" "$commit"
tar -xf "$workspace/expected.tar" -C "$workspace/expected"

list_entries "$workspace/expected" > "$workspace/expected.entries"
hash_files "$workspace/expected" > "$workspace/expected.sha256"
for archive in git composer; do
    LC_ALL=C sort "$evidence/$archive.sha256" | diff - "$workspace/expected.sha256" \
        || not_pass undetermined "The retained $archive archive hashes do not match the qualified commit."
done
if grep '^other ' "$workspace/expected.entries"; then
    not_pass content 'The published content contains an entry that is not a file or a directory.'
fi
for path in "${required_paths[@]}"; do
    [[ -e "$workspace/expected/$path" ]] || not_pass content "The published content is missing a required path: $path"
done
for file in "${required_files[@]}"; do
    [[ -f "$workspace/expected/$file" ]] || not_pass content "The published content is missing a required file: $file"
done
clean_run git -C "$workspace/repository" -c core.quotePath=false ls-tree -r --name-only "$commit" -- \
    "${required_paths[@]}" > "$workspace/required.files"
while IFS= read -r file; do
    [[ -f "$workspace/expected/$file" ]] || not_pass content "The published content is missing a required file: $file"
done < "$workspace/required.files"
for path in "${governance_paths[@]}"; do
    [[ ! -e "$workspace/expected/$path" ]] || not_pass content "The published content contains a development governance file: $path"
done

# 3. Require one unambiguous distribution record.
cd "$workspace/project"
clean_run curl -q --fail --silent --show-error "$registry_url" > "$workspace/registry.json" \
    || availability_in_doubt undetermined 'The package metadata could not be read.'
unambiguous_json "$workspace/registry.json" \
    || availability_in_doubt undetermined 'The package metadata is not one unambiguous JSON document.'
jq -e --arg package "$package" --arg version "${version#v}" '
    [.packages[$package][] | select((.version | ascii_downcase | ltrimstr("v")) == $version)]
' "$workspace/registry.json" > "$workspace/records.json" \
    || availability_in_doubt undetermined 'The package metadata is not valid.'
case "$(jq length "$workspace/records.json")" in
    0) availability_in_doubt channel "The package metadata has no record of $version." ;;
    1) ;;
    *) not_pass channel "The package metadata has more than one record of $version." ;;
esac
jq -e --arg version "$version" --arg commit "$commit" --arg url "$archive_url/$commit" '
    .[0] | select(.version == $version and .dist.type == "zip" and .dist.url == $url and .dist.reference == $commit
        and (.source == null or .source.reference == $commit))
    | {version, dist, source}
' "$workspace/records.json" \
    || not_pass channel "The distribution record of $version does not deliver the archive of the qualified commit."

# 4. Install the exact version in an isolated project and prove what Composer installed.
printf '%s\n' '{"minimum-stability":"stable","config":{"preferred-install":"dist"}}' > composer.json
verify_composer --version
verify_composer config preferred-install
verify_composer config repositories
requirements=("$package:$version")
[[ -z "$dependency" ]] || requirements+=("$dependency:$dependency_constraint")
verify_composer require --prefer-install=dist "${requirements[@]}" \
    || availability_in_doubt undetermined "Composer could not install $version."

verify_installed() {
    jq -e --arg package "$1" --arg version "${2#v}" --arg commit "$3" '
        [.packages[] | select((.name | ascii_downcase) == $package)]
        | select(length == 1) | .[0]
        | select((.version | ltrimstr("v")) == $version and ."installation-source" == "dist"
            and .dist.reference == $commit and (.source == null or .source.reference == $commit)
            and ."install-path" == "../" + $package)
        | {name, version, "installation-source", "install-path", dist, source}
    ' vendor/composer/installed.json
}
unambiguous_json vendor/composer/installed.json \
    || not_pass undetermined 'The Composer installation record is not one unambiguous JSON document.'
verify_installed "$package" "$version" "$commit" \
    || not_pass channel "Composer did not record one dist installation of $version at the qualified commit."
jq -e --slurpfile records "$workspace/records.json" --arg package "$package" '
    def identity: {type, url, reference, shasum};
    $records[0][0] as $record | .packages[] | select(.name == $package)
    | (.dist | identity) == ($record.dist | identity)
        and ($record.source == null or (.source | identity) == ($record.source | identity))
' vendor/composer/installed.json > /dev/null \
    || not_pass channel 'The installed distribution differs from the package metadata read before the installation.'
if [[ -n "$dependency" ]]; then
    verify_installed "$dependency" "${dependency_constraint%@*}" "$dependency_commit" \
        || not_pass channel "Composer did not install $dependency from dist at the expected commit."
fi

# 5. Compare the type and the content of every installed entry.
installed="$PWD/vendor/$package"
[[ -d "$installed" && ! -L "$installed" ]] || not_pass channel 'The installed package is not a regular directory.'
printf 'Installed package directory: %s\n' "$installed"
list_entries "$installed" > "$workspace/installed.entries"
diff "$workspace/expected.entries" "$workspace/installed.entries" \
    || not_pass channel 'The installed entries differ from the qualified content.'
hash_files "$installed" > "$workspace/installed.sha256"
diff "$workspace/expected.sha256" "$workspace/installed.sha256" \
    || not_pass channel 'The installed files differ from the qualified content.'
printf 'Mechanical verification passed: %s matches %s.\n' "$version" "$commit"
trap - EXIT

# The audit result is separate from the verification.
audit_status=0
verify_composer audit --abandoned=fail || audit_status=$?
printf 'Strict Composer audit exit status: %s\n' "$audit_status"
exit "$audit_status"
