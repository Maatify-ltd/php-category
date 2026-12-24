<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Repository;

use DateTimeImmutable;
use Maatify\Category\ImageAssignment\Default\Command\ClearCategoryImageAssignmentDefaultCommand;
use Maatify\Category\ImageAssignment\Assignment\Command\CreateCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\RestoreCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\SoftDeleteCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Default\Command\SetCategoryImageAssignmentDefaultCommand;
use Maatify\Category\ImageAssignment\Ordering\Command\UpdateCategoryImageAssignmentDisplayOrderCommand;

/** Write port for the Category-owned Media Asset assignment lifecycle. */
interface CategoryImageAssignmentCommandRepositoryInterface
{
    /** Inserts a record using the supplied mutation time and returns its generated identity. */
    public function create(CreateCategoryImageAssignmentCommand $command, DateTimeImmutable $occurredAt): int;

    /**
     * Moves the row within its current ordering scope. An unchanged position still counts as success.
     * Returns false only when there is no matching non-deleted row. An implementation must throw when
     * the row exists but its position could not be written.
     */
    public function updateDisplayOrder(
        UpdateCategoryImageAssignmentDisplayOrderCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool;

    /** Returns false when the target is missing or soft-deleted. */
    public function setDefault(
        SetCategoryImageAssignmentDefaultCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool;

    /** Returns false when the target is missing or soft-deleted. */
    public function clearDefault(
        ClearCategoryImageAssignmentDefaultCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool;

    /** Marks a non-deleted row deleted. Returns false when there is no matching non-deleted row. */
    public function softDelete(
        SoftDeleteCategoryImageAssignmentCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool;

    /**
     * Clears the deletion marker. Returns false when there is no matching deleted row.
     * Keeps the stored position unless a non-deleted row in the scope holds it;
     * otherwise assigns the position after the scope's last non-deleted row.
     */
    public function restore(
        RestoreCategoryImageAssignmentCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool;
}
