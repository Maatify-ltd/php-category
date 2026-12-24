# Package archive verification

Run the structural archive check from the repository checkout with Git,
Composer, Bash, and tar available. Pass the exact candidate commit approved
for verification.

```bash
candidate=$(git rev-parse HEAD)
bash scripts/ci/check-package-archives.sh "$candidate"
```

The check builds Git and Composer archives from that commit and compares each
archive to the tracked distribution tree, including every file under src/,
the schema, and the consumer documentation. The Composer input also includes
dummy development files to verify that local vendor/, composer.lock, and
.env never enter the archive. The command reports the full candidate SHA for
each passing comparison and exits nonzero if a file is missing, additional,
or different. Record the SHA, both command results, and the CI run alongside
release qualification evidence.

## Historical RC.2 verification

This check repeats the structural comparison, the pre-publication presentation
checks, and the clean Composer installation probe on the published RC.2 content. It
is historical evidence and does not qualify a new release. RC.2 keeps its own
verifier, which checks the exact Persistence RC required by that release.

Use a new clone of the `v1.0.0-rc.2` tag without any other files, including ignored
ones, and run the command from its root:

```bash
(
    set -euo pipefail
    unset GIT_DIR GIT_WORK_TREE GIT_COMMON_DIR GIT_INDEX_FILE
    unset GIT_OBJECT_DIRECTORY GIT_ALTERNATE_OBJECT_DIRECTORIES GIT_NAMESPACE GIT_REPLACE_REF_BASE
    export GIT_NO_REPLACE_OBJECTS=1
    candidate=077e5693aec227a1b2551f18f0cef0b2a4db4987
    test "$(git rev-parse --show-toplevel)" = "$(pwd -P)"
    test "$(git rev-parse --verify --quiet 'refs/tags/v1.0.0-rc.2^{commit}')" = "$candidate"
    test "$(git rev-parse --verify 'HEAD^{commit}')" = "$candidate"
    checkout_changes=$(git status --porcelain --untracked-files=all --ignored=matching)
    test -z "$checkout_changes"

    # Git status can hide a changed file, so compare every file with its committed content.
    git ls-tree -r -z "$candidate" |
        while IFS= read -r -d '' entry; do
            metadata=${entry%%$'\t'*}
            file=${entry#*$'\t'}
            test -f "$file"
            test ! -L "$file"
            test "$(git hash-object --no-filters -- "$file")" = "${metadata##* }"
            case "${metadata%% *}" in
                100644) test ! -x "$file" ;;
                100755) test -x "$file" ;;
                *) exit 1 ;;
            esac
        done

    bash scripts/ci/check-package-archives.sh "$candidate" --release-candidate 1.0.0-rc.2
)
```

The verifier runs only when the tag, the checked-out commit, and the content and
executable state of every file match the qualified commit. Any other local file, or
a Git error, also stops the command.

The exact RC.2 `main` SHA passed Full Applicable CI, both archive checks, and review
of the release presentation and Composer requirements.
[RC.2 qualification evidence in PR #71](https://github.com/Maatify-ltd/php-category/pull/71#issuecomment-6901230691).

## Prepared release verification

CI invokes `--verify-prepared`. It reads the undated version from the specified
commit's CHANGELOG and runs only the structural comparison when there is none. The
version can be a release candidate, such as `1.0.0-rc.3`, or a Stable release, such
as `1.0.0`. Pass `--release-candidate <version>` to check one exact version of
either kind.

The prepared README, CHANGELOG, and SECURITY files must show that exact version. A
release candidate is listed in SECURITY as `Prepared Release Candidate`, and its
installation command can use `@RC`. A Stable release is listed as
`Prepared Stable Release` without a stability flag. Until the first Stable release
is published, SECURITY keeps `Stable release lines` as `None`.

The check covers the release presentation obligations as follows. A passing command
does not replace the Lead review.

| Obligation | Checked by the command | Lead review |
| --- | --- | --- |
| `RP-MANIFEST` | Package identity, license, and Persistence range | — |
| `RP-FILES` | Every tracked distribution file in both archives | — |
| `RP-DIST` | Both archives match the commit, and Composer installs the candidate | — |
| `RP-CL-STRUCT` | One undated section for the version, in first position | — |
| `RP-ID-TARGET` | README Version badge | Required |
| `RP-INSTALL` | One README installation command for the version | Required |
| `RP-SEC-LIFECYCLE` | SECURITY state of the version and of the Stable lines | Required |
| `RP-NO-FALSE-PUB` | — | Required |
| `RP-TIME-SCOPE` | — | Required |
| `RP-CL-SEMANTIC` | — | Required |

The qualification probe inspects the local Category TAR through synthetic
Composer metadata and resolves Persistence from its published distribution.

The current CI matrix verifies Stable PHP 8.4, 8.5, and 8.6. Before qualifying a
release that admits a later PHP 8 minor that has reached Stable, add that minor
to the compatibility matrix and record the actual PHP version and test results
on the candidate SHA. Simulated Composer probes cover
the eligibility range. A PHP prerelease can provide exploratory results.

## Published artifact verification

This check proves that Composer delivers the qualified package. It needs Bash, Git,
Composer, curl, and jq. The values shown verify `v1.0.0-rc.2`. For another version,
set `version` to its tag and `reference` to the SHA in its release qualification
evidence, never to a SHA read from the tag or from Packagist.

Packagist delivers the GitHub archive of the tag, so the command builds the expected
files from the qualified commit before it installs anything. RC.2 also needs
an explicit requirement on its exact Persistence release candidate, because the
temporary project keeps `minimum-stability: stable`. Releases that depend on a
Stable Persistence version do not: leave out that requirement and the check that
follows it.

```bash
(
    set -eu
    version=v1.0.0-rc.2
    reference=077e5693aec227a1b2551f18f0cef0b2a4db4987
    workspace=$(mktemp -d) || exit 1
    mkdir -p "$workspace"/{project,home,composer,cache,tmp,expected}
    printf 'Verification workspace: %s\n' "$workspace"
    cd "$workspace/project"

    clean_run() {
        env -i PATH="$PATH" HOME="$workspace/home" TMPDIR="$workspace/tmp" \
            COMPOSER_HOME="$workspace/composer" COMPOSER_CACHE_DIR="$workspace/cache" "$@"
    }
    verify_composer() {
        clean_run composer --no-interaction --no-plugins --no-scripts "$@"
    }

    clean_run git clone --quiet --no-checkout \
        https://github.com/Maatify-ltd/php-category.git "$workspace/repository"
    tagged=$(clean_run git -C "$workspace/repository" rev-parse --verify "refs/tags/$version^{commit}")
    test "$tagged" = "$reference"
    clean_run git -C "$workspace/repository" archive --output="$workspace/expected.tar" "$reference"
    tar -xf "$workspace/expected.tar" -C "$workspace/expected"

    cat > composer.json <<'JSON'
{"minimum-stability":"stable","config":{"preferred-install":"dist"}}
JSON
    verify_composer --version
    verify_composer config preferred-install
    verify_composer config repositories

    clean_run curl -q --fail --silent --show-error \
        https://repo.packagist.org/p2/maatify/php-category.json > "$workspace/registry.json"
    jq -e --arg version "$version" --arg reference "$reference" '
        .packages["maatify/php-category"][] | select(.version == $version)
        | select(.dist.type == "zip" and .dist.reference == $reference
            and .dist.url == "https://api.github.com/repos/Maatify-ltd/php-category/zipball/" + $reference)
        | {version, dist, source}
    ' "$workspace/registry.json"

    verify_composer require --prefer-install=dist "maatify/php-category:$version" \
        maatify/php-persistence:1.0.0-rc.1@RC
    jq -e --arg version "$version" --arg reference "$reference" '
        .packages[]
        | select(.name == "maatify/php-category" and .version == $version)
        | select(."installation-source" == "dist" and .dist.reference == $reference)
        | {name, version, "installation-source", "install-path", dist, source}
    ' vendor/composer/installed.json
    jq -e '
        .packages[]
        | select(.name == "maatify/php-persistence" and .version == "v1.0.0-rc.1")
        | select(."installation-source" == "dist"
            and .dist.reference == "34c3b874525d36ae064c162cdd553bc75d18772b")
        | {name, version, "installation-source", "install-path", dist, source}
    ' vendor/composer/installed.json
    installed="$PWD/vendor/maatify/php-category"
    test -d "$installed"
    printf 'Installed package directory: %s\n' "$installed"

    diff -r "$workspace/expected" "$installed"
    for internal in .agents .claude AGENTS.md docs/php-engineering-standards; do
        if [ -e "$installed/$internal" ] || [ -L "$installed/$internal" ]; then
            printf 'Development governance file in the installed package: %s\n' "$internal" >&2
            exit 1
        fi
    done
    printf 'The installed package matches %s and contains no development governance files.\n' "$reference"

    audit_status=0
    verify_composer audit --abandoned=fail || audit_status=$?
    printf 'Strict Composer audit exit status: %s\n' "$audit_status"
    exit "$audit_status"
)
```

Save the output with the publication evidence. The isolated home and cache
start empty, and the clean environment clears inherited repository,
authentication, platform, install-mode, and security-policy overrides. The
project uses the public Packagist configuration and verifies the observed
installation mode against the intended SHA. Stop on missing or ambiguous
resolution evidence or a source fallback.

The command stops if the package is not installed from `dist`, if any installed file is
missing, extra, or different, or if the package contains files that only govern its
development, such as agent instructions and the pinned standards. If Packagist
reports another distribution address, stop and establish which qualified archive
that address delivers before you install. Do not choose the archive to compare
after seeing the installed files.

Use the printed workspace and installed directory paths to confirm that the file
hashes and Lead acceptance in the qualification evidence belong to the same SHA, and
that `composer.json`, the runtime tree, schema, README, CHANGELOG, SECURITY, Package
Reference, Usage Guide, examples, and other required files are present. Record the content and release presentation
result separately from the strict Composer audit. Run the appropriate
published Consumer Verification Harness and record its result separately.
The standalone CI harness verifies the checkout installed from a temporary VCS
repository. Remove the temporary workspace once all evidence has been recorded.

If the verification fails, record the cause with the result:

| Cause | Evidence | Next step |
| --- | --- | --- |
| Distribution channel | The tag and the qualified content are correct, but the metadata, a cache, a mirror, or the repository configuration delivers something else | Correct the channel and repeat the verification without a new release |
| Published content | The content of the published version is wrong | Publish a new version. Do not move or replace the published tag |
| Not determined | The evidence does not establish either cause | The result stays NOT PASS until the cause is known |

### Published v1.0.0-rc.2

**Published Artifact Verification passed.** Two isolated Composer projects
using PHP 8.4.27 and Composer 2.11.2 installed Category `v1.0.0-rc.2` from
Packagist via ZIP `dist` at `077e5693aec227a1b2551f18f0cef0b2a4db4987`.
Both resolved `maatify/php-persistence` `v1.0.0-rc.1` via ZIP `dist` at
`34c3b874525d36ae064c162cdd553bc75d18772b`. The installed Category files
matched the exact release Git archive. Platform requirements, production
autoload, and `composer audit --abandoned=fail` passed.

**Published Consumer Verification Harness passed twice.** The unmodified
harness from the release SHA ran against the installed packages on MySQL
Community 8.4.9 in two isolated databases. Each run verified 132 public types,
Host transaction control, and concurrent creation, and left no package tables
or triggers. [Published RC.2 verification in PR #71](https://github.com/Maatify-ltd/php-category/pull/71#issuecomment-6901321368).

### Published v1.0.0-rc.1

Packagist resolved `v1.0.0-rc.1` through `dist` to
`57d160f7850a21b6908f343085e7dac644b87e86`. Composer installed it at
`vendor/maatify/php-category` from the [GitHub ZIP distribution](https://api.github.com/repos/Maatify-ltd/php-category/zipball/57d160f7850a21b6908f343085e7dac644b87e86).
The clean project used PHP 8.4.27 and resolved the artifact's legacy
`maatify/persistence` requirement to `v1.4.0`. A runtime smoke using the
installed schema and public facade passed on MySQL 8.4.9 and rolled back the
writes across all five package tables.

**Published Consumer Verification Harness: PASS.** The unmodified harness
from tag `v1.0.0-rc.1` passed in two separate clean Composer projects, each
installing the exact release through `dist`. Both runs used PHP 8.4.27 and
MySQL 8.4.9, verified 131 public types, and left no package tables or triggers
after cleanup. [Published RC.1 consumer verification in PR #69](https://github.com/Maatify-ltd/php-category/pull/69#issue-6403318206).

**Strict Composer audit: NOT PASS.** `composer audit --abandoned=fail` reported
zero security advisories and exited with status 1 because the tagged dependency
resolved to the abandoned `maatify/persistence` v1.4.0.

**Published Artifact Verification: NOT PASS against the current pinned
standard.** The RC.1 archive omits the required root `llms.txt` and
`examples/`. Its usage guide is at the legacy `docs/USAGE_GUIDE.md` path
instead of `docs/guides/USAGE_GUIDE.md`.
