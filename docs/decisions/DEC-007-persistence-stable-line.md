# DEC-007 — Consume the Persistence Stable Major 1 line

## Decision Metadata

| Field | Value |
|---|---|
| Decision ID | DEC-007 |
| Title | Consume the Persistence Stable Major 1 line |
| Status | SUPERSEDED |
| Superseded By | [DEC-011](DEC-011-persistence-1-1-floor.md) |
| Scope / Concern | Shared Ordering, Pagination, and Transactions |
| Decision Authority / Deciders | Project Owner, authorizing the move to Persistence Stable before the standards upgrade |
| Canonical Contract / Current Owner | [Category Package Reference](../../CATEGORY_PACKAGE_REFERENCE.md) |
| Supersedes | [DEC-001](DEC-001-persistence-rc-migration.md) |

## Context

[DEC-001](DEC-001-persistence-rc-migration.md) pinned the exact
`maatify/php-persistence 1.0.0-rc.1` trial and required a published Persistence
Stable before Category Stable. That line is now
[published on Packagist](https://packagist.org/packages/maatify/php-persistence#v1.0.0).
The central Package Building standard ends RC trials at that point and
requires consumers to move before they upgrade their adopted standards.

## Decision

Declare `maatify/php-persistence:^1.0`. The floor is `1.0.0` because it provides
every shared Ordering, Pagination, and Transaction API that Category uses.
Verify the lowest and latest compatible resolutions in CI. Keep
`minimum-stability: stable` without an RC allowance.

Category, Image Assignment, and Content Field creation retain their scope locks
and use the shared current read in an active transaction. The runner and
repositories continue to share the Host PDO connection.

## Rationale

A caret range lets a Host resolve one Persistence release for all its packages,
which an exact pin can prevent. The scope locks serialize allocation, and the
current read observes the latest committed positions after the lock is acquired
even when the Host transaction holds an older snapshot. Both concerns belong to
Category's schema and remain necessary with the Stable release.

## Consequences

Published Category RC.1 and RC.2 retain the dependencies recorded at their
tags. Hosts that handle shared exceptions or read `SortDirectionEnum` case names
follow the migration notes in the [changelog](../../CHANGELOG.md).

Replacing the scope locks with the optional protected Ordering API is outside
this decision and needs its own review. A release carrying this range requires
release qualification and Owner authorization.
