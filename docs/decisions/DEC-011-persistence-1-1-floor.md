# DEC-011 — Require Persistence 1.1 as the lowest Stable release

## Decision Metadata

| Field | Value |
|---|---|
| Decision ID | DEC-011 |
| Title | Require Persistence 1.1 as the lowest Stable release |
| Status | ACTIVE |
| Scope / Concern | Shared Ordering, Pagination, and Transactions |
| Decision Authority / Deciders | Project Owner |
| Canonical Contract / Current Owner | [Category Package Reference](../../CATEGORY_PACKAGE_REFERENCE.md) |
| Supersedes | [DEC-007](DEC-007-persistence-stable-line.md) |

## Context

[DEC-007](DEC-007-persistence-stable-line.md) moved Category to the Persistence
Stable line with `^1.0`. [DEC-010](DEC-010-technical-php-compatibility.md) lowers
the minimum PHP version to 8.4.0. Persistence `1.0.0` requires at least PHP
8.4.27, so the lowest-dependency check on platform 8.4.0 resolves `1.1.0`
instead. The range would then claim a version that Category does not test.

## Decision

Declare `maatify/php-persistence:^1.1`. Verify the lowest and latest compatible
resolutions in CI. Keep `minimum-stability: stable` without an RC allowance.

Category, Image Assignment, and Content Field creation retain their scope locks
and use the shared current read in an active transaction. The runner and
repositories continue to share the Host PDO connection.

## Rationale

Version 1.1.0 is the first Stable release that installs on every PHP version
Category admits, so the declared floor is also the tested floor. The scope locks
and current reads remain necessary for the reasons recorded in DEC-007.

## Consequences

A Host that pins Persistence `1.0.0` must move to 1.1 or later. Published
Category RC.1 and RC.2 keep the dependencies recorded at their tags. Replacing
the scope locks with the optional protected Ordering API still needs its own
review.
