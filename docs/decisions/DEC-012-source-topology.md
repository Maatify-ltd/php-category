# DEC-012 — Move the source to the canonical topology before 1.0.0

## Decision Metadata

| Field | Value |
|---|---|
| Decision ID | DEC-012 |
| Title | Move the source to the canonical topology before 1.0.0 |
| Status | ACTIVE |
| Scope / Concern | Source layout, namespaces, and production autoload mapping |
| Decision Authority / Deciders | Project Owner; Engineering Leadership for the name map and the autoload mapping |
| Canonical Contract / Current Owner | [Category Package Reference](../../CATEGORY_PACKAGE_REFERENCE.md#source-topology) |
| Supersedes | — |

## Context

The upgraded Package Building Standard requires `Domain → Capability →
Responsibility` placement before the first Stable release. RC.2 used
`Infrastructure/`, `Contract/`, and `Api/` directories, kept criteria with DTOs,
and mapped `Maatify\Category\` to `src/Category/` next to seven other prefixes.
The new placement changes class names that RC.2 published.

## Decision

Move the source during the RC line and declare a Multi Domain topology. Use the
single production mapping `Maatify\Category\` to `src/`. Keep short class names,
methods, and behavior. Provide a
[name map](../guides/NAMESPACE_MIGRATION.md) and no aliases.

## Rationale

The Owner allows breaking changes until `1.0.0`. The same move after `1.0.0`
would need a new major version. One mapping makes every path match its
namespace. Keeping the old mappings would rename 14 fewer classes, but the
`Facade` and `Exception` namespaces would each span two directories.

## Consequences

Hosts must update 82 published class names, including names stored as strings or
in PHP-serialized values. Classes of the Category domain now contain the segment
`Category` twice. The schema and stored data do not change.

Separating the management and consumer contracts of the public APIs is a
different change and needs its own decision.
