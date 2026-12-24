# DEC-008 — Keep sibling positions unique across move and restore

## Decision Metadata

| Field | Value |
|---|---|
| Decision ID | DEC-008 |
| Title | Keep sibling positions unique across move and restore |
| Status | ACTIVE |
| Scope / Concern | Position after a Category move, position after restoration, and Category restoration under a deleted parent |
| Decision Authority / Deciders | Project Owner |
| Canonical Contract / Current Owner | [Category Package Reference](../../CATEGORY_PACKAGE_REFERENCE.md) |

## Context

A Category moved to another parent kept the position it had among its former
siblings. A restored Category, Content Field, or Image Assignment kept its old
position even when a newer row had taken it. Both left two non-deleted rows on
one position. A later reorder between tied rows could report success without
changing the visible order.

Creation and movement reject a deleted parent, but restoration accepted one and
left a non-deleted Category under a deleted parent.

## Decision

- A Category moved to a different parent takes the position after the last
  non-deleted sibling there. Moving it to its current parent keeps its position.
- A restored Category, Content Field, or Image Assignment returns to its stored
  position while no non-deleted row holds it. Otherwise it takes the position
  after the last non-deleted row in its scope.
- Restoring a Category whose parent is deleted is rejected with
  `CategoryNotFoundException`, as creation and movement already are. Content,
  Content Field, and Image Assignment restoration keeps its existing
  parent-state contract.

Restoration locks the owning or parent Category, then the row, then its
ordering scope. Occupancy and allocation use current reads, consistent with
[DEC-003](DEC-003-current-mutation-scope.md).

## Rationale

A position has meaning only among siblings, so a new parent needs a new one.
Returning to a free position keeps the order an operator last saw. Appending
when it is taken leaves every other row where it is. Locking the parent first
matches the order used by parent soft deletion.

## Consequences

Moves and restorations can change `display_order`, and restoring a subtree must
start from its top. They also lock the ordering scope, so concurrent mutations
of one sibling set can wait or end in a MySQL deadlock, as creation and
reordering already can. The Host decides whether to retry.

Positions already tied by an earlier version stay tied until the Host runs the
[optional repair](../../schema/README.md#repair-positions-tied-by-an-earlier-version).
