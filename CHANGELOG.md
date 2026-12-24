# Changelog

All notable changes to this package will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Removed

- **Breaking:** `CategoryQueryReaderInterface::findActiveById()`. The package has
  used the locking `findActiveByIdForUpdate()` since before RC.1. Use `findById()`
  and check `deletedAt` for a read without a lock. Custom implementations can
  delete the method.
- **Breaking:** `CategoryPersistenceException::imageRoleRepositoryNotConfigured()`.
  The Image Role repository is a required dependency, so nothing throws it.

### Fixed

- Concurrent creation of the first root Categories no longer stores several of them
  on position 1 under `READ COMMITTED`. One of the callers can receive a lock wait
  timeout or a deadlock instead, as already happens under `REPEATABLE READ`.
  Positions already tied stay tied until the Host runs the
  [optional repair](schema/README.md#repair-positions-tied-by-an-earlier-version).

## [1.0.0-rc.3] - 2026-12-24

### Added

- Paginated consumer reads for root Categories, child Categories, Content, Content
  Fields, and Image Assignments. The consumer lists return at most 100 records, so
  later visible records were unreachable. **Breaking** for custom implementations of
  the four visible read ports published in RC.2, which must add the new methods. The
  consumer API and service contracts are new since RC.2 and already include them.
- `CategoryContentFieldFormatEnum::assertStorableValue()` checks a value against its
  format and the storage limits. `assertValue()` keeps its RC.2 behavior.

### Changed

- **Breaking:** The constructors of `CreateCategoryContentFieldCommand` and
  `UpdateCategoryContentFieldCommand` reject JSON beyond the
  [storage limits](CATEGORY_PACKAGE_REFERENCE.md#json-value-checks). They previously
  accepted it, and the failure came later from the database. This includes a few
  unusual number spellings that MySQL could store. Stored values stay readable.
- **Breaking:** 82 classes published in RC.2 move to new namespaces. The move
  itself does not change short names, methods, the schema, or stored data. Hosts
  must update imports, names stored as strings, and PHP-serialized values. There
  are no aliases. See the [name map](docs/guides/NAMESPACE_MIGRATION.md).
- **Breaking:** The six reads that return only visible records move to a read-only
  facade, `CategoryFacadeInterface::consumer()`, which a Host can inject without the
  mutations. The methods are removed from the Category, Content, Content Field, and
  Image Assignment APIs and services. Their parameters, results, and exceptions do
  not change. Custom implementations of the facade contract and direct construction of
  the facade or these services must also be updated. See the
  [migration steps](docs/guides/NAMESPACE_MIGRATION.md#move-the-consumer-reads).
- Require PHP `^8.4` in place of the security patch floors in RC.2. CI now also
  covers PHP 8.6. Every PHP version that RC.2 admits remains eligible. The Host
  remains responsible for running a patched PHP version.
- **Breaking:** Require `maatify/php-persistence:^1.1` in place of the exact
  `1.0.0-rc.1` trial. Hosts must remove the direct RC requirement and stability
  allowance that the RC.2 installation command added. Published RC.2 keeps the
  dependency recorded at its tag.
- **Breaking:** Reordering and position allocation follow the Persistence
  Stable contract. Position allocation inside a transaction stops after 64
  locking tail reads with the shared `OrderingExecutionException`. A reorder whose transaction or
  savepoint cannot be settled throws `TransactionExecutionException` or the
  original driver failure. The Host must then check its transaction and
  connection before reuse, as described in the
  [persistence contract](CATEGORY_PACKAGE_REFERENCE.md#persistence-contract).
- **Breaking:** Shared `SortDirectionEnum` cases are named `Asc` and
  `Desc`. The `ASC` and `DESC` aliases and the backing values still work. Code that reads case names
  or stores PHP-serialized enum values must be updated.
- **Breaking:** Restoring a Category under a soft-deleted parent now throws
  `CategoryNotFoundException`. Restore the parent first.
- **Breaking:** Moving a Category to a different parent now places it after the
  last sibling there instead of keeping its former position number.
- **Breaking:** Restoring a Category, Content Field, or Image Assignment whose
  position was taken now places it last in its scope. A free position is kept.
- `CategoryFactory::forHost()` also uses its lookup connection when restoring
  inside a Host transaction, to discover the latest committed parent or owner,
  which the restore tries to lock first.
- **Breaking:** The Category, Content Field, and Image Assignment mutation query
  reader ports each gain a lookup method used by restoration. Custom
  implementations must add it.
- **Breaking:** Command and DTO inputs that accept an integer or string identity
  now reject every other type with `CategoryInvalidArgumentException`. Methods
  that declare an `int` identity, such as reads, are unchanged.
  Callers without strict types previously had such values converted to an ID,
  and callers with strict types received a `TypeError`.
- **Breaking:** The `updateDisplayOrder()` method of the command repository ports
  returns `false` only for a missing or deleted row. Custom implementations must
  throw when an existing row's position could not be written.
- Document that the Host PDO must use `PDO::ERRMODE_EXCEPTION`.
- Category Content uses the language identity already used by Image Assignments
  and Content Fields. Existing installations must follow the
  [Content schema upgrade](schema/README.md#upgrade-an-existing-category-content-schema).

### Fixed

- Writing a JSON Content Field value that MySQL cannot store now throws
  `CategoryInvalidArgumentException` before the write instead of a raw
  `PDOException` from the database. The [limits](CATEGORY_PACKAGE_REFERENCE.md#json-value-checks)
  cover nesting depth and number range.
- The Composer author email is `support@maatify.dev`.
- The public API and service contracts document the failures of every mutation,
  including storage and transaction failures. Host static analysis no longer
  reports a valid `catch` for those failures as unreachable. Source comments
  also state sort keys, page sizes, one-based positions, and null criteria.
- Moves and restorations no longer leave two rows on one position, which could
  make a later reorder report success without changing the order. Existing ties
  need the [optional repair](schema/README.md#repair-positions-tied-by-an-earlier-version).
- Setting an Image Role to its current status now succeeds inside an older Host
  snapshot instead of throwing `CategoryImageRoleNotFoundException`.
- Localized Content whose language has no collation weight no longer conflicts
  with unlocalized Content.
- Stored or generated integers that are malformed or exceed the PHP integer
  range now throw `CategoryPersistenceException`. They were previously converted
  to another number, so a create could return the wrong ID.
- A reorder whose position was not written now throws
  `CategoryPersistenceException` instead of reporting the existing row as missing.

## [1.0.0-rc.2] - 2026-11-15

### Changed

- Adopt the Maatify Proprietary License for RC.2. Written
  authorization is available free of charge. Published RC.1 retains its MIT
  license.
- Enforce PHP security patch floors in Composer with
  `>=8.4.27 <8.5 || >=8.5.12 <9.0`. The compatibility matrix covers Stable PHP
  8.4 and 8.5. Later PHP 8 minors retain forward Composer eligibility.
- Use `maatify/php-persistence 1.0.0-rc.1` for shared Ordering, Pagination, and
  Transactions. Consumers using shared request/result types or explicit
  transaction wiring must update their imports.
- Allocate display order from current MySQL state inside a Host transaction
  for Category, Image Assignment, and Content Field creation.

### Fixed

- Declare `ext-ctype` as a Composer runtime requirement so installation checks
  for the extension used to validate newly created record IDs.
- Keep same-value updates successful for existing Category, Content, and Content
  Field rows when MySQL reports zero changed rows. Missing or deleted rows still
  follow the existing error contract. [#62](https://github.com/Maatify-ltd/php-category/issues/62)
- Read the current ordering scope for Category, Content Field, and Image
  Assignment reorders inside a Host transaction. Image Assignment default
  mutations support an optional lazy same-primary lookup for older Host
  snapshots.
- Use MySQL collation equality for Image Assignment and Content Field reads,
  identity, and ordering, including Image Assignment defaults. Existing
  installations must follow the [schema upgrade](schema/README.md#upgrade-an-existing-image-assignment-or-content-field-schema).

## [1.0.0-rc.1] - 2026-09-15

### Added

- Initial standalone extraction of the reusable Category and optional Category
  Content domain/application contracts.
- MySQL schema, PDO repositories, shared Persistence transaction runner, and real-engine
  Integration tests for hierarchy, lifecycle, ordering, and visibility.
- Root Package Reference and standards-aligned Composer/CI configuration.
- Added the practical [Consumer Usage Guide](docs/guides/USAGE_GUIDE.md) for factory
  setup, the five Domain APIs, exact scopes, lifecycle, pagination, and
  end-to-end Host workflows.
- Expanded management query APIs with shared Persistence pagination,
  Category-owned SQL search by code, public management `getByCode()`, and
  unit, MySQL Integration, and standalone consumer coverage through the
  public Facade APIs.
- Added typed Content `name` and `description` inline updates and typed
  Content Field value inline updates that preserve the atomic format/value
  invariant.
- Added the Image Assignment consumer workflow with explicit `assign()`,
  `reorder()`, and `remove()` operations, typed exact scope input, and
  lifecycle/default/order/read coverage through the public Facade APIs.
- Completed public consumer-surface verification, stale API/alias review,
  package-boundary checks, and standalone external Composer consumer
  verification against the v1 runtime.

### Changed

- Removed Category-owned UTC timestamp normalization. Hosts provide
  `Maatify\SharedCommon\Contracts\ClockInterface` and its timezone; Category
  persists timestamp values as supplied and hydrates them using that Host Clock
  timezone.
- Reconciled package documentation with the selective pinned standards adoption
  and the current v1 runtime contract.
- Replaced the former command-service composition with a thin `CategoryFacade`,
  five Domain APIs, split domain services, domain-owned read contracts and PDO
  adapters, and a framework-neutral package-level `CategoryFactory`.
- Documented separate management and consumer visibility reads, bounded
  unpaginated lists, deterministic ordering, and management query behavior
  while keeping Search Category-owned and SQL-based.
- Corrected the pagination sort-key contract: Image Assignment and Content
  Field default to the explicit `business_order` key while
  `category_id` retains direct Category ID semantics.
- Kept existing full-form mutation operations intact while exposing typed
  partial operations for safe inline editing. Category and Image Role retain
  their existing dedicated operations; Image Assignment exposes consumer-oriented
  `assign()`, `reorder()`, and `remove()` operations with typed
  default and restore mutations. No generic `updateField()` contract or
  Media/Storage workflow was added.
- Finalized the Release Candidate installation, lifecycle, and security
  documentation for `v1.0.0-rc.1`.
- Corrected the previous content model to unified Category Content,
  supporting one unlocalized (`language_code = NULL`) row and localized rows
  under a database-enforced logical identity.
- Added first-class Category Image Assignments with exact nullable
  language/platform scopes, stable NULL-safe identity, independent shared
  ordering, soft-delete/restore lifecycle, management reads, and ancestor-aware
  consumer reads. Category stores only the host-provided Media Asset identity;
  Media lifecycle remains outside the package.
- Added explicit Category Image Assignment defaults within exact
  (category_id, role_id, language_code, platform) scopes. Each scope allows
  zero or one active default, with shared-transaction Set/Clear mutations and a
  conditional generated MySQL uniqueness identity; no automatic fallback or
  promotion exists.
- Added the package-owned Category Image Role registry with immutable globally
  unique keys, typed active/inactive status, soft-delete/restore lifecycle,
  permanent key reservation, management reads, and Role-aware exact Image
  Assignment identity, ordering, and consumer visibility.
- Added first-class Host-defined Category Content Fields with exact nullable
  language/platform scopes, typed text/html/json formats, LONGTEXT storage,
  NULL-safe identity reserved across soft deletion, independent shared ordering,
  management reads, and exact ancestor-aware consumer reads.
- Migrated Category orchestration from its local transaction implementation to
  the published `maatify/persistence:^1.3` transaction contract. Hosts provide
  `PdoTransactionRunner` with the same PDO used by Category persistence;
  caller-owned outer transactions remain Host-owned.

[Unreleased]: https://github.com/Maatify-ltd/php-category/compare/v1.0.0-rc.3...HEAD
[1.0.0-rc.3]: https://github.com/Maatify-ltd/php-category/releases/tag/v1.0.0-rc.3
[1.0.0-rc.2]: https://github.com/Maatify-ltd/php-category/releases/tag/v1.0.0-rc.2
[1.0.0-rc.1]: https://github.com/Maatify-ltd/php-category/releases/tag/v1.0.0-rc.1
