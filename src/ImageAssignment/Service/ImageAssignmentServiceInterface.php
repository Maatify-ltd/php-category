<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Service;

use Maatify\Category\Common\Enum\CategoryDeletedStateEnum;
use Maatify\Category\ImageAssignment\Assignment\Command\CreateCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;
use Maatify\Category\ImageAssignment\Default\Command\ClearCategoryImageAssignmentDefaultCommand;
use Maatify\Category\ImageAssignment\Default\Command\SetCategoryImageAssignmentDefaultCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\RestoreCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\SoftDeleteCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Ordering\Command\UpdateCategoryImageAssignmentDisplayOrderCommand;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentCollectionDTO;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentDTO;
use Maatify\Category\ImageAssignment\Query\Management\Criteria\CategoryImageAssignmentListCriteriaDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Public application contract for Image Assignment mutations, visible reads, and
 * management reads.
 *
 * An integer identity below 1 throws CategoryInvalidArgumentException.
 *
 * Stored values fail in two ways. A value that cannot be read as its column type, such
 * as a malformed timestamp, and an invalid generated identity throw
 * CategoryPersistenceException. A readable value that breaks a rule of a package
 * DTO, such as a position below 1, throws CategoryInvalidArgumentException.
 *
 * Driver failures that are not classified propagate unchanged, usually as
 * PDOException.
 *
 * Mutations can also throw Persistence's TransactionExecutionException when the
 * transaction cannot be settled, and its OrderingExecutionException when a position
 * cannot be allocated or written. After these or a driver failure, a Host that owns
 * the transaction must check it and the connection before reuse.
 */
interface ImageAssignmentServiceInterface
{
    /**
     * Assigns a media asset to an exact Category scope and returns the assignment identity.
     * A supplied Role must be active and non-deleted.
     *
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When the Category is missing or deleted.
     * @throws \Maatify\Category\ImageRole\Exception\CategoryImageRoleNotFoundException When the supplied Role does not exist.
     * @throws \Maatify\Category\ImageRole\Lifecycle\Exception\CategoryImageRoleUnavailableException When the supplied Role is inactive or deleted.
     * @throws \Maatify\Category\ImageAssignment\Assignment\Exception\CategoryImageAssignmentAlreadyExistsException When the scope has the media asset, including on a deleted assignment.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function assign(CreateCategoryImageAssignmentCommand $command): int;

    /**
     * Moves a non-deleted assignment to a one-based position within its exact Category,
     * Role, language, and platform scope. A position after the last assignment selects the
     * last position.
     *
     * @throws \Maatify\Category\ImageAssignment\Exception\CategoryImageAssignmentNotFoundException When the assignment is missing or deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function reorder(UpdateCategoryImageAssignmentDisplayOrderCommand $command): void;

    /**
     * Sets the default assignment for its exact scope, replacing any previous default atomically.
     *
     * @throws \Maatify\Category\ImageAssignment\Exception\CategoryImageAssignmentNotFoundException When the assignment is missing or deleted.
     * @throws \Maatify\Category\Common\Exception\CategoryInvalidArgumentException When the lookup connection supplied to CategoryFactory::forHost() is not valid.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function setDefault(SetCategoryImageAssignmentDefaultCommand $command): void;

    /**
     * Clears the selected assignment’s default flag without promoting another assignment.
     *
     * @throws \Maatify\Category\ImageAssignment\Exception\CategoryImageAssignmentNotFoundException When the assignment is missing or deleted.
     * @throws \Maatify\Category\Common\Exception\CategoryInvalidArgumentException When the lookup connection supplied to CategoryFactory::forHost() is not valid.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function clearDefault(ClearCategoryImageAssignmentDefaultCommand $command): void;

    /**
     * Marks the assignment deleted and clears its default flag while keeping the stable assignment identity.
     * Removes the assignment reversibly; use restore() to make it visible again.
     *
     * @throws \Maatify\Category\ImageAssignment\Exception\CategoryImageAssignmentNotFoundException When the assignment is missing or already deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function remove(SoftDeleteCategoryImageAssignmentCommand $command): void;

    /**
     * Restores the deleted assignment under its existing identity with its default flag clear.
     * It returns to its stored position, or to the end of its scope when a
     * non-deleted row holds that position.
     *
     * @throws \Maatify\Category\ImageAssignment\Exception\CategoryImageAssignmentNotFoundException When the assignment is missing or not deleted.
     * @throws \Maatify\Category\Common\Exception\CategoryInvalidArgumentException When the lookup connection supplied to CategoryFactory::forHost() is not valid.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function restore(RestoreCategoryImageAssignmentCommand $command): void;

    /**
     * Returns visible assignments in the exact language, platform, and Role scope, ordered
     * by display order and identity. A null dimension, including the Role, matches only
     * assignments without that value. Assignments of an inactive or deleted Role are not
     * visible.
     */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryImageAssignmentScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryImageAssignmentCollectionDTO;

    /**
     * Finds the Image Assignment by identity under the requested deletion state, independently of consumer visibility.
     *
     * @throws \Maatify\Category\ImageAssignment\Exception\CategoryImageAssignmentNotFoundException When no row matches in the requested deletion state.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function getByIdForManagement(
        int $assignmentId,
        CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
    ): CategoryImageAssignmentDTO;

    /** Lists Image Assignment records under the supplied management criteria in deterministic order. */
    public function listForManagement(
        CategoryImageAssignmentListCriteriaDTO $criteria,
    ): CategoryImageAssignmentCollectionDTO;

    /**
     * Returns a management page, base total, and filtered count for Image Assignment
     * records under the supplied criteria.
     *
     * The page request sets the page size (20 by default, 1 to 100) and the sort. The
     * maxResults criterion is not used.
     *
     * Sort keys: business_order, category_id, display_order, media_asset_id, id,
     * created_at. A missing or unknown key selects business_order, the order of
     * listForManagement().
     * The direction is resolved separately: a missing or invalid direction selects
     * ascending, and a valid direction also applies when the key is replaced.
     *
     * @return PageResultDTO<CategoryImageAssignmentDTO>
     */
    public function paginateForManagement(
        CategoryImageAssignmentListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO;
}
