# DEC-009 — Use the collation-equivalent identity for Content languages

## Decision Metadata

| Field | Value |
|---|---|
| Decision ID | DEC-009 |
| Title | Use the collation-equivalent identity for Content languages |
| Status | ACTIVE |
| Scope / Concern | Category Content language identity and its upgrade |
| Decision Authority / Deciders | Project Owner |
| Canonical Contract / Current Owner | [Category Package Reference](../../CATEGORY_PACKAGE_REFERENCE.md) and [Category schema](../../schema/README.md) |

## Context

Category Content mapped a NULL language to an empty string in its generated
identity. MySQL gives some non-null values, such as U+200D, no collation weight,
so they compared equal to that string. Localized Content using such a value was
rejected as a duplicate of unlocalized Content.

## Decision

Derive the Content language identity with the digest that
[DEC-004](DEC-004-collation-equivalent-scopes.md) defines for Image Assignments
and Content Fields, including its separate NULL token.

## Rationale

One identity rule now covers every nullable language in the package. Case,
accent, and trailing-space equality stays the same, because the digest is
derived from the same collation.

## Consequences

Existing installations apply an additional
[schema upgrade](../../schema/README.md#upgrade-an-existing-category-content-schema).
The new identity only separates values that the former one merged, so stored
rows cannot conflict and no data correction is needed.
