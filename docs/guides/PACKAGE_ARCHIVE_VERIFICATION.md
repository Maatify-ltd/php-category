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
version can be a release candidate, such as `1.0.0-rc.4`, or a Stable release, such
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

### Retain the qualification evidence

Published artifact verification needs the file hashes of both qualified archives.
The archive check removes its own workspace, so run the check and build the
archives to keep in one step, from a checkout of the candidate commit:

```bash
(
    set -euo pipefail
    version=1.2.3
    candidate=<full commit SHA>
    test "$(git rev-parse HEAD)" = "$candidate"
    evidence=$(mktemp -d)
    mkdir "$evidence"/{git,composer}

    bash scripts/ci/check-package-archives.sh "$candidate" --release-candidate "$version" \
        2>&1 | tee "$evidence/archive-check.log"

    git clone --quiet . "$evidence/source"
    git -C "$evidence/source" checkout --quiet --detach "$candidate"
    git -C "$evidence/source" archive --output="$evidence/git.tar" "$candidate"
    COMPOSER_ROOT_VERSION="$version" composer --no-interaction --no-plugins --no-scripts \
        --working-dir="$evidence/source" archive --format=tar --dir="$evidence" --file=composer
    for archive in git composer; do
        tar -xf "$evidence/$archive.tar" -C "$evidence/$archive"
        (cd "$evidence/$archive" && find . -type f -exec shasum -a 256 {} +) \
            | LC_ALL=C sort > "$evidence/$archive.sha256"
    done
    cmp "$evidence/git.sha256" "$evidence/composer.sha256"
    (cd "$evidence" && shasum -a 256 git.sha256 composer.sha256 git.tar composer.tar)
    printf 'Qualification evidence: %s\n' "$evidence"
)
```

A failure at any step means that the candidate is not qualified. Then complete the
qualification record on GitHub, before the release is authorized:

1. Post the version, the full commit SHA, the output of the command, and the complete
   content of `git.sha256` and `composer.sha256` in the qualification record.
2. The Lead reviews the files extracted from these two archives. The recorded
   acceptance names the version, the commit, and the SHA-256 of both lists.
3. Do not edit either comment afterwards. Repeat the step and the acceptance in new
   comments if anything changes.

## Published artifact verification

After a version is published, prove that Composer delivers the qualified package.
The [verifier](https://github.com/Maatify-ltd/php-category/blob/main/scripts/ci/verify-published-package.sh)
needs Bash, Git, Composer, curl, jq, and shasum.

### Qualification evidence

Use the evidence retained in the [qualification record](#retain-the-qualification-evidence).
Copy it to a directory outside the repository:

| File | Content |
| --- | --- |
| `qualification.json` | The version, the commit, and the link to the recorded Lead acceptance |
| `git.sha256` | The recorded list for the qualified Git archive |
| `composer.sha256` | The recorded list for the qualified Composer archive |

```json
{
  "version": "v1.2.3",
  "commit": "<full commit SHA>",
  "acceptance": {"result": "PASS", "reference": "<link to the recorded acceptance>"}
}
```

Before you run the command, confirm that `shasum -a 256 git.sha256 composer.sha256`
gives the values named in the acceptance. Missing, incomplete, or contradictory
evidence means that the verification did not pass. Do not create or correct the
hashes or the acceptance after publication, and never take the commit from the tag or
from Packagist.

### Command

```bash
bash scripts/ci/verify-published-package.sh <version-tag> <qualified-commit> <evidence-directory>
```

Before it installs anything, the command compares the evidence with the qualified
commit and the published tag, and requires exactly one Packagist record that
delivers the GitHub archive of that commit. It then installs the version in a new
project with an empty Composer home and cache, and requires one installation from
`dist`. Every installed entry must have the type and the content of the qualified
one, so a missing, extra, changed, or linked file fails. The package must also contain
the complete runtime, schema, examples, and consumer documentation, and no files that
only govern development, such as agent instructions and the pinned standards.

A release that requires an exact prerelease dependency also needs its package name,
its constraint, and its commit, as RC.2 did:

```text
maatify/php-persistence 1.0.0-rc.1@RC 34c3b874525d36ae064c162cdd553bc75d18772b
```

### Result

A passing command is mechanical evidence. Published Artifact Verification passes
only when the evidence is also confirmed to be the one retained at qualification and
its acceptance reference leads to that acceptance. Save the output,
and record the strict Composer audit separately. Run the appropriate published
Consumer Verification Harness and record its result separately too. The standalone CI
harness verifies the checkout installed from a temporary VCS repository. The command
keeps its workspace for inspection. Remove it once all evidence has been recorded.

When the verification does not pass, the command prints NOT PASS and the cause. A step
that fails before the cause is known, such as a Composer setup failure, is reported as
`undetermined`. Record the printed result:

| Cause | Meaning | Next step |
| --- | --- | --- |
| `channel` | The qualified content is intact, but the metadata, a cache, a mirror, or the repository configuration delivers something else | Correct the channel and repeat the verification without a new release |
| `content` | The content of the published version is wrong | Publish a new version. Do not move or replace the published tag |
| `undetermined` | The evidence is not enough to establish either cause | The result stays NOT PASS until the cause is known |

A failed verification does not make a version unpublished. The version stays
Published while Composer can still resolve and install it. When the command prints
`Publication State: RE-VERIFY`, or other evidence contradicts availability, check
the availability again before you state either.

### Published v1.0.0-rc.3

**Published Artifact Verification passed.** The verifier installed Category
`v1.0.0-rc.3` from Packagist via ZIP `dist` at
`df8531cc81e4d7603720046700ea9675a323e241`, using PHP 8.5.13 and Composer 2.11.3.
Every installed entry matched the content recorded and accepted at qualification.
`maatify/php-persistence` resolved to `v1.2.0`. The strict Composer audit passed.

**Published Consumer Verification Harness passed twice.** The unmodified harness from
the release SHA ran in two isolated Composer projects with the package installed from
Packagist, on separate MySQL 8.0.16 databases. Each run verified 153 public types,
Host transaction control, and concurrent creation, and left no package tables or
triggers. [Published RC.3 verification in PR #92](https://github.com/Maatify-ltd/php-category/pull/92#issuecomment-8041327961).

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
