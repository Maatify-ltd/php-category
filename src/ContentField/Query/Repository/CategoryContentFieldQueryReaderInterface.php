<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Query\Repository;

use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldDTO;

/** Read port consumed by Content Field mutation orchestration. */
interface CategoryContentFieldQueryReaderInterface
{
    /** Returns the row regardless of deletion state, or null when the identity is absent. */
    public function findContentFieldById(int $fieldId): ?CategoryContentFieldDTO;

    /** Finds and locks a Category Content Field regardless of soft-delete state. */
    public function findContentFieldByIdForUpdate(int $fieldId): ?CategoryContentFieldDTO;

    /**
     * Returns the owning Category identity without locking the field, or null when the row is missing.
     * Restoration calls this before its transaction to choose its first lock. The result can be outdated.
     */
    public function findContentFieldOwnerIdForRestore(int $fieldId): ?int;
}
