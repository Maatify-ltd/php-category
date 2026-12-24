<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Repository;

use DateTimeImmutable;
use Maatify\Category\ContentField\Mutation\Command\CreateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\RestoreCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\SoftDeleteCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\UpdateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Ordering\Command\UpdateCategoryContentFieldDisplayOrderCommand;

/** Write port for the complete Category Content Field lifecycle. */
interface CategoryContentFieldCommandRepositoryInterface
{
    /** Inserts a record using the supplied mutation time and returns its generated identity. */
    public function create(CreateCategoryContentFieldCommand $command, DateTimeImmutable $occurredAt): int;

    /** Writes the mutable data for a non-deleted row. An unchanged row still counts as success. */
    public function update(UpdateCategoryContentFieldCommand $command, DateTimeImmutable $occurredAt): bool;

    /**
     * Moves the row within its current ordering scope. An unchanged position still counts as success.
     * Returns false only when there is no matching non-deleted row. An implementation must throw when
     * the row exists but its position could not be written.
     */
    public function updateDisplayOrder(
        UpdateCategoryContentFieldDisplayOrderCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool;

    /** Marks a non-deleted row deleted. Returns false when there is no matching non-deleted row. */
    public function softDelete(
        SoftDeleteCategoryContentFieldCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool;

    /**
     * Clears the deletion marker. Returns false when there is no matching deleted row.
     * Keeps the stored position unless a non-deleted row in the scope holds it;
     * otherwise assigns the position after the scope's last non-deleted row.
     */
    public function restore(
        RestoreCategoryContentFieldCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool;
}
