<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Repository;

use DateTimeImmutable;
use Maatify\Category\Category\Lifecycle\Command\CreateCategoryCommand;
use Maatify\Category\Category\Hierarchy\Command\MoveCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\RestoreCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\SoftDeleteCategoryCommand;
use Maatify\Category\Category\Ordering\Command\UpdateCategoryDisplayOrderCommand;
use Maatify\Category\Category\Lifecycle\Command\UpdateCategoryStatusCommand;

/**
 * Write port for Category persistence.
 *
 * The Category application receives mutation timestamps from the Host-provided
 * ClockInterface. Persistence adapters only persist the supplied timestamp and
 * delegate display-order mechanics to the approved persistence capability.
 */
interface CategoryCommandRepositoryInterface
{
    /** Inserts a record using the supplied mutation time and returns its generated identity. */
    public function create(CreateCategoryCommand $command, DateTimeImmutable $occurredAt): int;

    /**
     * Returns true when the non-deleted Category is moved or already under the requested parent.
     * A different parent assigns the position after its last non-deleted child.
     */
    public function move(MoveCategoryCommand $command, DateTimeImmutable $occurredAt): bool;

    /** Marks a non-deleted row deleted. Returns false when there is no matching non-deleted row. */
    public function softDelete(SoftDeleteCategoryCommand $command, DateTimeImmutable $occurredAt): bool;

    /**
     * Clears the deletion marker. Returns false when there is no matching deleted row.
     * Keeps the stored position unless a non-deleted row in the scope holds it;
     * otherwise assigns the position after the scope's last non-deleted row.
     */
    public function restore(RestoreCategoryCommand $command, DateTimeImmutable $occurredAt): bool;

    /** Writes the status for a non-deleted row. An unchanged row still counts as success. */
    public function updateStatus(UpdateCategoryStatusCommand $command, DateTimeImmutable $occurredAt): bool;

    /**
     * Moves the row within its current ordering scope. An unchanged position still counts as success.
     * Returns false only when there is no matching non-deleted row. An implementation must throw when
     * the row exists but its position could not be written.
     */
    public function updateDisplayOrder(UpdateCategoryDisplayOrderCommand $command, DateTimeImmutable $occurredAt): bool;
}
