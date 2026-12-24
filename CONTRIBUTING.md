# Contributing — maatify/php-category

## Scope

Keep this repository framework-neutral and focused on the reusable Category,
Category Content, Content Field, Image Role, and Image Assignment capabilities.
Their domain APIs, thin package Facade, and framework-neutral Factory are
package-owned boundaries. Do not add Catalog, Product, Admin/Slim, presentation,
or Host-specific integrations to this package.

The stable package contract is [CATEGORY_PACKAGE_REFERENCE.md](CATEGORY_PACKAGE_REFERENCE.md).
Detailed architecture notes belong under `docs/` and must link back to that
reference.

## Ways to contribute

- Report a reproducible bug or propose a focused documentation improvement.
- Submit a narrowly scoped change with the required Unit and real-engine
  Integration coverage when behavior changes in any owned capability.
- Discuss architecture or public-contract changes before implementation when
  they affect package boundaries, dependencies, schema, or compatibility.

## Local verification

Work from a repository checkout with PHP, Composer 2.11.2, Git, Bash, jq, and Docker
with Compose v2 available. Run
these checks from the repository root:

```bash
php scripts/ci/check-php-interpreter.php 8.4 # use 8.5 or 8.6 when running that minor
bash scripts/ci/check-composer-php-boundaries.sh
composer validate --strict
bash scripts/ci/test-composer-download.sh
# For the latest-dependency CI jobs, in a disposable clone only, first run:
#   composer config --unset platform.php
bash scripts/ci/composer-download.sh update --no-interaction --prefer-dist --no-progress --prefer-stable
# For the lowest-dependency CI job, keep the platform and add --prefer-lowest.
bash scripts/ci/check-package-php-syntax.sh
composer dump-autoload --optimize --strict-psr
composer check-platform-reqs
composer audit --no-interaction --abandoned=fail
composer check:style
composer analyse
composer test:unit
bash scripts/ci/check-package-archives.sh HEAD --verify-prepared
bash scripts/ci/with-category-mysql.sh --install-schema php examples/category-workflow.php
CATEGORY_MYSQL_VERSION=8.0.16 CATEGORY_MIGRATION_EXPECTED_MYSQL_VERSION=8.0.16 \
    bash scripts/ci/with-category-mysql.sh bash scripts/ci/check-scope-equality-migration.sh
composer test:integration
```

The interpreter check logs the actual PHP version and verifies that it is a
Stable release of the expected minor. The boundary probe reads `require.php` and
uses Composer to check the 8.4.0 minimum, each later PHP 8 minor through 8.7, and
rejection outside the range. Unsetting `platform.php` lets Composer resolve the
newest dependencies for the running PHP version instead of PHP 8.4.0. See
[release qualification](docs/guides/PACKAGE_ARCHIVE_VERIFICATION.md#prepared-release-verification)
for the checks required when a forward-eligible PHP minor reaches Stable.

`composer-download.sh` runs the given Composer command and repeats it only when a
download fails temporarily, for example with HTTP 429. It makes at most three
attempts, waiting 60 and then 240 seconds. A dependency conflict, a missing file,
or a third temporary failure stops at once. Tests are never repeated.
`test-composer-download.sh` proves this against a local server that fails on
purpose.

`composer check:style` checks package-owned PHP with the PHP CS Fixer rule set in
`.php-cs-fixer.dist.php` and does not change files. `composer format` applies the
same rules. CI checks the style once, on PHP 8.4. `composer analyse` covers the
source, tests, and examples.

The archive check compares the Git and Composer archives with the committed tree.
With `--verify-prepared`, as in CI, it also checks the release presentation and a
clean Composer installation when the CHANGELOG has an undated release section. It
reads the committed state, so commit your changes first. See
[package archive verification](docs/guides/PACKAGE_ARCHIVE_VERIFICATION.md).

CI runs each test once per job, as `composer test:unit` and
`composer test:integration`. `composer test` runs both suites together.

Every Integration test uses its own database session. It starts only on an empty
test database and refuses any other without changing it. If an interrupted run left
tables in your own test database, empty that database yourself. After each test,
the shared base class records open transactions, ends the test's sessions, lists
every table, view, trigger, routine, and event that the package schema does not
own, and then removes everything the test created. Each cleanup step runs even if another one failed. Any residue or
failed step fails the test. `CategoryIntegrationResidueTest` proves this with tests
that leave residue on purpose.

`composer test:integration` and `composer test` need Docker. Both run through the
MySQL wrapper; `composer test:unit` does not. The MySQL wrapper uses the checkout’s `tests/compose.integration.yaml`.
It waits for a real MySQL query to succeed, discovers the disposable loopback
port, and disposes of the database and its volumes after each run. The pinned
default is MySQL 8.0.16. Use `CATEGORY_MYSQL_VERSION` and
`CATEGORY_MYSQL_PLATFORM` to select a supported verification image when
needed. Integration tests and the consumer install the schema from their own
package boundaries. The public example receives the installed schema through
`--install-schema`.

The migration check uses the RC.1 schema at `57d160f` from
`tests/Fixtures/Migration/` in the checkout. It verifies conflict
refusal before any DDL, data retention, partial migration recovery and schema
parity with a fresh install. CI requires the actual MySQL 8.0.16 server for this
check.

Run the external harness twice, as in CI. Each invocation installs the current
checkout commit through Composer in a fresh consumer root. It checks production
autoload, the Persistence version and distribution, a Host rollback, and
concurrent creation on real MySQL.

```bash
for run in 1 2; do
    bash scripts/ci/with-category-mysql.sh bash scripts/ci/run-standalone-consumer.sh
done
```

For workflow lint and the package-owned whitespace check, use:

```bash
docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint@sha256:887a259a5a534f3c4f36cb02dca341673c6089431057242cdc931e9f133147e9
bash scripts/ci/test-package-whitespace.sh
: "${BASE_SHA:?Set BASE_SHA to the full integration base commit SHA}"
bash scripts/ci/check-package-whitespace.sh workflow_dispatch "$BASE_SHA" "$(git rev-parse HEAD)"
```

For local or manually started checks, choose the full commit SHA at the intended
integration boundary, such as the phase branch base or `main` as appropriate.
Pass it as `BASE_SHA` locally or as the `base_sha` workflow input on GitHub.
It must identify a commit strictly before HEAD in its history. A missing base,
HEAD itself, or a commit outside that history fails verification.

The package does not commit `composer.lock`; Composer may create it temporarily
during local verification. Remove it before committing.

## Pull Request expectations

- Keep each PR within one clearly stated scope and follow the Phase Stack
  workflow in the pinned engineering standards.
- Do not add unrelated refactors, Host integrations, or framework bindings.
- Describe the starting branch, changed files, verification results, and any
  remaining limitation or deferred work.
- Do not merge directly to `main`; the repository owner approves the final
  merge.

## Change requirements

- Preserve public typed contracts and naming suffixes.
- Add or update Unit and real-engine Integration coverage for behavior changes.
- Keep PHPStan at level max with zero baseline or hidden suppressions.
- Update `CATEGORY_PACKAGE_REFERENCE.md` only when the stable package contract
  changes; put detailed architecture notes under `docs/`.

## Security and architecture discussions

Do not report vulnerabilities in a public issue. Use the private reporting route
described in [SECURITY.md](SECURITY.md).

Architecture changes that affect package boundaries, public contracts,
Composer dependencies, schema, persistence behavior, or host isolation require
an explicit discussion and an approved decision before implementation.
