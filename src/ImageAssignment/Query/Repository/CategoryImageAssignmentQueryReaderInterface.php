<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Query\Repository;

use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentDTO;

/** Read port consumed by Image Assignment mutation orchestration. */
interface CategoryImageAssignmentQueryReaderInterface
{
    /** Returns the row regardless of deletion state, or null when the identity is absent. */
    public function findImageAssignmentById(int $assignmentId): ?CategoryImageAssignmentDTO;

    /** Finds and locks an Image Assignment regardless of soft-delete state. */
    public function findImageAssignmentByIdForUpdate(int $assignmentId): ?CategoryImageAssignmentDTO;

    /**
     * Returns the owning Category identity without locking the assignment, or null when the row is missing.
     * Restoration calls this before its transaction to choose its first lock. The result can be outdated.
     */
    public function findImageAssignmentOwnerIdForRestore(int $assignmentId): ?int;
}
