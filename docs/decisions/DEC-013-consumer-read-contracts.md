# DEC-013 — Separate the consumer read contracts before 1.0.0

## Decision Metadata

| Field | Value |
|---|---|
| Decision ID | DEC-013 |
| Title | Separate the consumer read contracts before 1.0.0 |
| Status | ACTIVE |
| Scope / Concern | Public management and consumer contracts of the facade, Domain APIs, and services |
| Decision Authority / Deciders | Project Owner; Engineering Leadership for the design and its limits |
| Canonical Contract / Current Owner | [Category Package Reference](../../CATEGORY_PACKAGE_REFERENCE.md#services-and-contracts) |
| Supersedes | — |

## Context

Consumer reads return only visible records and accept no status or deleted-state
choice. Management reads can inspect the other records. The two uses had separate
read ports, but four Domain APIs and their services offered both, together with
the mutations. A Host that only displayed data therefore received the mutations
as well. The Package Building Standard requires separate contracts for distinct
management and consumer uses.

## Decision

Add `CategoryFacadeInterface::consumer()`, which returns a read-only facade with
`categories()`, `contents()`, `contentFields()`, and `images()`. Each one has its own
API and service with separate contracts, placed in the `Query/Consumer` capability
of its Domain. Move the six visible reads there with unchanged signatures and
behavior, and remove them from the existing APIs and services.

The five existing accessors keep their names and serve mutations and management
reads. Image Roles have no consumer reads. There are no aliases, deprecated methods,
or transition period.

## Alternatives considered

- Two entry points, `management()` and `consumer()`, with renamed management
  contracts. This would also break every management call without changing behavior.
- New contracts next to the old methods. The mixed contract would then remain in
  `1.0.0`, and its removal would need a new major version.
- No separation. The standard allows that only when the two uses are not distinct.

## Consequences

This breaks contracts published in RC.2, as the Owner allows until `1.0.0`. Hosts
update the calls to six methods. Hosts that implement these contracts or construct
the facade, APIs, or services themselves also update those classes. The
[migration guide](../guides/NAMESPACE_MIGRATION.md#move-the-consumer-reads) lists the
changes. Management calls through `CategoryFactory` do not change.

The consumer facade limits which PHP operations are available. It does not replace
Host authorization. The schema, stored data, SQL, visibility rules, transactions,
locks, and `CategoryFactory` signatures do not change.
