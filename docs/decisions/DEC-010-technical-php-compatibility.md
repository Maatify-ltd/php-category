# DEC-010 — Declare technical PHP compatibility without security patch floors

## Decision Metadata

| Field | Value |
|---|---|
| Decision ID | DEC-010 |
| Title | Declare technical PHP compatibility without security patch floors |
| Status | ACTIVE |
| Scope / Concern | Composer interpreter eligibility and Stable PHP verification |
| Decision Authority / Deciders | Project Owner |
| Canonical Contract / Current Owner | [Composer manifest](../../composer.json) and [Category Package Reference](../../CATEGORY_PACKAGE_REFERENCE.md#composer-and-platform-contract) |
| Supersedes | [DEC-006](DEC-006-php-forward-eligibility.md) |

## Context

[DEC-006](DEC-006-php-forward-eligibility.md) allowed forward eligibility within
PHP 8 and kept the security patch floors 8.4.27 and 8.5.12 in Composer. The
upgraded Composer and CI standards define `require.php` as technical
compatibility. PHP security patches belong to the project that owns the runtime.
PHP 8.6 has also reached Stable and is admitted by the package.

## Decision

Declare `php: ^8.4` and set the development solver platform to its lowest
version, `8.4.0`. No patch minimum is declared because Category has no known
technical need for one.

Run the full compatibility checks on Stable PHP 8.4, 8.5, and 8.6. Each job
verifies and records the actual interpreter. The latest-dependency jobs resolve
against that interpreter; the lowest-dependency job uses the `8.4.0` platform.

## Rationale

A security floor in a library blocks installation on runtimes that work and does
not keep any runtime patched. Resolving against the actual interpreter prevents
the minimum platform from hiding newer compatible dependencies.

## Consequences

Composer accepts PHP 8.4 and 8.5 patches that earlier candidates rejected. Hosts
own the choice of a patched runtime. A later PHP 8 minor must pass the same
checks before a release that admits it once that minor is Stable. Published
RC.1 and RC.2 keep the constraints recorded at their tags.
