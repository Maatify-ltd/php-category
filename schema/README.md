# Category schema

The canonical stable contract is [CATEGORY_PACKAGE_REFERENCE.md](../CATEGORY_PACKAGE_REFERENCE.md).

This directory contains the package-owned persistence contract for Categories
and Category Contents, extensible Category Content Fields, plus Category Image
Assignments and the Category Image Role registry.

The package requires MySQL 8.0.16 or later. This minimum is part of the storage
contract because the database schema relies on enforced `CHECK` constraints.
Integration verification uses the same required runtime version.

## Included tables

- `maa_category_categories`
- `maa_category_category_contents`
- `maa_category_category_image_roles`
- `maa_category_category_content_fields`
- `maa_category_category_image_assignments`

Apply [category.sql](category.sql). It creates exactly the five tables and the
package-owned self-parent triggers:

- `trg_maa_category_categories_parent_not_self_ai`
- `trg_maa_category_categories_parent_not_self_bu`

The schema contains no Host, Catalog, Product, Pricing, Inventory, or Media
tables. Timestamps are supplied by the Host through
`Maatify\SharedCommon\Contracts\ClockInterface` and stored as the values that
Clock provides; Category does not choose or normalize a timezone. Soft deletion
uses nullable `deleted_at`. Internal foreign keys use `RESTRICT` for
delete and update operations. Category creation obtains the next positive
`display_order` for the nullable `parent_id` scope through the shared
`maatify/php-persistence` Ordering API inside the application transaction. A
move to a different parent allocates a position the same way. Restoring a
Category, Content Field, or Image Assignment keeps its stored position when no
non-deleted row holds it and otherwise allocates the next one.

Category Image Roles are package-owned registry records with immutable,
globally unique `role_key` values and typed exact-lowercase `active`/`inactive`
status stored with `utf8mb4_bin` and enforced by a binary `CHECK`. A
soft-deleted key remains reserved and restoration preserves the same identity.
Role semantics and media policy remain Host-owned.

Category Image Assignments are owned by Category and store only a validated
host-provided `media_asset_id`; there is deliberately no Media, Platform, or
Language foreign key. The exact scope is `(role_id, language_code, platform)`,
where every nullable dimension is a real value and not a fallback request.
`role_id` is an internal optional foreign key to the Role registry; NULL is the
generic/unclassified scope. The stable identity
`(category_id, media_asset_id, role_id, language_code, platform)` remains unique
across soft deletion through generated NULL-safe identity columns. The
generated `ordering_scope` lets the application use the shared Ordering API
independently for each Category and exact Role/language/platform scope.
Role-scoped assignments require an active, non-deleted Role on creation;
inactive or deleted Roles hide existing assignments from consumer reads while
management reads retain them. Default is an explicit property of Category Image
Assignment within one exact scope (category_id, role_id, language_code,
platform); zero or one active default is allowed and no automatic fallback or
promotion exists. is_default is constrained to 0/1, and a conditional
generated default_scope_identity is unique only for active default rows, so
multiple non-default and soft-deleted rows remain allowed. Default mutation is
explicit through Set/Clear commands, independent of display_order; soft
deletion clears it and restoration leaves the assignment non-default.

Category Content creation, content updates, soft deletion, and restoration
are exposed through the public Content Domain API (`CategoryFacade::contents()`);
consumers do not need direct SQL for that lifecycle. The `(category_id, language_code)` identity remains
unique and immutable. `language_code = NULL` represents unlocalized Content; a
non-NULL value represents localized Content. A stored generated identity column
makes NULL a single database uniqueness value, so MySQL enforces at most one
unlocalized row per Category as well as one row per non-NULL language code.
Empty-string language codes are rejected by the schema and are not an
alternative to NULL. The identity uses the same collation digest as Image
Assignments and Content Fields, so NULL never equals a non-NULL language.

Category Content Fields are Host-defined key/value records with immutable
`(category_id, field_key, language_code, platform)` identity. The four exact
scope combinations are supported independently; management criteria distinguish
an omitted scope filter from an exact NULL/NULL scope, while consumer reads
require one exact scope and never fallback. `format` is exactly lowercase
`text`, `html`, or `json` through its case-sensitive `utf8mb4_bin` column
collation; values use `LONGTEXT`, and `JSON_VALID` enforces the syntax and MySQL
limits of exact lowercase `json` fields. Category does not sanitize, render, or interpret Host-defined keys. Field
ordering is independent per Category and exact scope through the shared
`maatify/php-persistence` Ordering API. The generated NULL-safe identity remains
unique across soft deletion.

## Upgrade an existing Image Assignment or Content Field schema

Language and platform scopes use MySQL `utf8mb4_unicode_ci` equality for
selection, identity, ordering, and Image Assignment defaults. Case, accents,
and trailing space weights compare as MySQL defines. SQL `NULL` remains its own
scope, including when a non-null spelling has zero collation weight. The schema
keeps the original spellings in `language_code` and `platform`.

For an installation with the former length-prefixed `ordering_scope` columns:

1. Take a verified backup, test the migration on a copy, and stop every writer
   to the Category tables. Keep writers stopped until the schema and application
   have both been updated. Use an account with SELECT, CREATE, INSERT, ALTER, and CREATE TEMPORARY
   TABLES access for the target database.
2. Apply [001-scope-equality.sql](migrations/001-scope-equality.sql) to that
   database in a dedicated MySQL batch session using input redirection and
   without `--force`. The file reports collisions and checks both tables before
   the first permanent DDL. It stops on multiple active defaults in a shared
   scope or an active position shared by previously separate scopes. Legacy
   same-scope position ties retain the normal identity tie-break.
3. If preflight reports collisions, use the reported scope, row IDs and counts
   to inspect the records. Have the Host choose the default and positions for
   the combined scope. Apply those explicit corrections under the old schema
   and rerun the migration. The migration itself preserves all business rows,
   identities, original spellings, status, position, and timestamps.
4. MySQL commits each `ALTER TABLE` independently. If one ALTER succeeded before
   a later error, keep writers stopped and inspect both table definitions with
   `SHOW CREATE TABLE`. Correct the cause and rerun the complete file in a new
   session. Reapplying its column definitions is safe on the already-upgraded
   table. If abandoning the upgrade, restore and verify the pre-upgrade backup
   before resuming the old application. Start the updated application only
   after both tables match the canonical schema. A clean installation uses
   [category.sql](category.sql).

The application and schema must be deployed together because each computes the
same generated scope key.

## Upgrade an existing Category Content schema

Installations created from RC.1 or RC.2 need
[002-content-language-identity.sql](migrations/002-content-language-identity.sql).
An RC.1 installation applies `001-scope-equality.sql` first.

1. Take a verified backup, test the migration on a copy, and stop writers to
   `maa_category_category_contents`. The `ALTER TABLE` rebuilds the table. The
   account needs the ALTER, CREATE, and INSERT privileges on it.
2. Apply the file in a MySQL batch session using input redirection.
3. Compare `SHOW CREATE TABLE maa_category_category_contents` with
   [category.sql](category.sql), then resume writers.

The new identity only separates values that the former one merged, so stored
rows cannot conflict. The migration preserves every row and can be rerun. The
application does not compute this identity, so either order of schema and
application deployment works.

## Repair positions tied by an earlier version

Earlier versions could leave two non-deleted rows on one position after a
Category move, any restoration, or concurrent creation of the first root
Categories under `READ COMMITTED`. The application no longer creates such ties,
but it does not change existing ones. These queries list them:

```sql
SELECT parent_id, display_order, COUNT(*) AS tied_rows
FROM maa_category_categories
WHERE deleted_at IS NULL
GROUP BY parent_id, display_order
HAVING COUNT(*) > 1;

SELECT ordering_scope, display_order, COUNT(*) AS tied_rows
FROM maa_category_category_content_fields
WHERE deleted_at IS NULL
GROUP BY ordering_scope, display_order
HAVING COUNT(*) > 1;

SELECT ordering_scope, display_order, COUNT(*) AS tied_rows
FROM maa_category_category_image_assignments
WHERE deleted_at IS NULL
GROUP BY ordering_scope, display_order
HAVING COUNT(*) > 1;
```

If a query returns rows, back up the table, stop its writers, and run the
matching statement. It renumbers the non-deleted rows of every scope from 1 in
the order that reads already return them, and leaves `updated_at` unchanged.

```sql
UPDATE maa_category_categories AS target
JOIN (
    SELECT id, ROW_NUMBER() OVER (PARTITION BY parent_id ORDER BY display_order, id) AS new_order
    FROM maa_category_categories
    WHERE deleted_at IS NULL
) AS ranked ON ranked.id = target.id
SET target.display_order = ranked.new_order
WHERE target.display_order <> ranked.new_order;

UPDATE maa_category_category_content_fields AS target
JOIN (
    SELECT id, ROW_NUMBER() OVER (PARTITION BY ordering_scope ORDER BY display_order, id) AS new_order
    FROM maa_category_category_content_fields
    WHERE deleted_at IS NULL
) AS ranked ON ranked.id = target.id
SET target.display_order = ranked.new_order
WHERE target.display_order <> ranked.new_order;

UPDATE maa_category_category_image_assignments AS target
JOIN (
    SELECT id, ROW_NUMBER() OVER (PARTITION BY ordering_scope ORDER BY display_order, id) AS new_order
    FROM maa_category_category_image_assignments
    WHERE deleted_at IS NULL
) AS ranked ON ranked.id = target.id
SET target.display_order = ranked.new_order
WHERE target.display_order <> ranked.new_order;
```
