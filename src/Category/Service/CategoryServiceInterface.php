<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Service;

use Maatify\Category\Common\Enum\CategoryDeletedStateEnum;
use Maatify\Category\Category\Hierarchy\Command\MoveCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\CreateCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\RestoreCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\SoftDeleteCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\UpdateCategoryStatusCommand;
use Maatify\Category\Category\Ordering\Command\UpdateCategoryDisplayOrderCommand;
use Maatify\Category\Category\Query\DTO\CategoryCollectionDTO;
use Maatify\Category\Category\Query\DTO\CategoryDTO;
use Maatify\Category\Category\Query\Management\Criteria\CategoryListCriteriaDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Public application contract for Category mutations, visible reads, and management
 * reads.
 *
 * An integer identity below 1 throws CategoryInvalidArgumentException.
 *
 * Stored values fail in two ways. A value that cannot be read as its column type, such
 * as an unknown status, and an invalid generated identity throw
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
interface CategoryServiceInterface
{
    /**
     * Creates a Category with a reserved code and returns its assigned identity.
     * A supplied parent must exist and be non-deleted.
     *
     * @throws \Maatify\Category\Category\Lifecycle\Exception\CategoryCodeAlreadyExistsException When any Category, including a deleted one, has the code.
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When the parent is missing or deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function create(CreateCategoryCommand $command): int;

    /**
     * Moves a Category within the hierarchy. Rejects missing or deleted parents
     * and moves that would create a cycle. A different parent places the
     * Category after its last non-deleted sibling there.
     *
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When the Category, its new parent, or an ancestor of that parent is missing or deleted.
     * @throws \Maatify\Category\Category\Hierarchy\Exception\CategoryCycleException When the new parent is a descendant of the Category.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function move(MoveCategoryCommand $command): void;

    /**
     * Marks a Category deleted after checking that it has no non-deleted direct children.
     * Its code remains reserved.
     *
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When the Category is missing or already deleted.
     * @throws \Maatify\Category\Category\Lifecycle\Exception\CategoryHasNonDeletedChildrenException When a direct child is not deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function softDelete(SoftDeleteCategoryCommand $command): void;

    /**
     * Restores the deleted Category using its existing identity and code.
     * Rejects a deleted parent. The Category returns to its stored position,
     * or to the end of its siblings when a non-deleted row holds that position.
     *
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When the Category is missing or not deleted, or its parent is missing or deleted.
     * @throws \Maatify\Category\Common\Exception\CategoryInvalidArgumentException When the lookup connection supplied to CategoryFactory::forHost() is not valid.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function restore(RestoreCategoryCommand $command): void;

    /**
     * Sets the status of a non-deleted Category.
     * Reapplying the current status succeeds without treating the row as missing.
     *
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When the Category is missing or deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function updateStatus(UpdateCategoryStatusCommand $command): void;

    /**
     * Moves a non-deleted Category to a one-based position among its siblings. A position
     * after the last sibling selects the last position.
     *
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When the Category is missing or deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function updateDisplayOrder(UpdateCategoryDisplayOrderCommand $command): void;

    /**
     * Returns an active, non-deleted Category whose entire ancestor chain is visible.
     *
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When the Category is missing or not visible.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function getById(int $categoryId): CategoryDTO;

    /** Returns a bounded list of visible root Categories in display-order and identity order. */
    public function listRootCategories(
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryCollectionDTO;

    /** Returns a bounded list of visible direct children of the selected parent in display-order and identity order. */
    public function listChildren(
        int $parentId,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryCollectionDTO;

    /**
     * Finds the Category by identity under the requested deletion state, independently of consumer visibility.
     *
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When no row matches in the requested deletion state.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function getByIdForManagement(
        int $categoryId,
        CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
    ): CategoryDTO;

    /**
     * Finds a Category by its code and the requested deletion state, independently of consumer visibility.
     *
     * @throws \Maatify\Category\Common\Exception\CategoryInvalidArgumentException When the code is blank or longer than 100 characters.
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When no row matches in the requested deletion state.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function getByCode(
        string $code,
        CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
    ): CategoryDTO;

    /** Lists Category records under the supplied management criteria in deterministic order. */
    public function listForManagement(CategoryListCriteriaDTO $criteria): CategoryCollectionDTO;

    /** Lists root Categories under the supplied management criteria in display-order and identity order. */
    public function listRootCategoriesForManagement(CategoryListCriteriaDTO $criteria): CategoryCollectionDTO;

    /** Lists direct children under the supplied management criteria in display-order and identity order. */
    public function listChildrenForManagement(int $parentId, CategoryListCriteriaDTO $criteria): CategoryCollectionDTO;

    /**
     * Returns a management page, base total, and filtered count for Category records under
     * the supplied criteria.
     *
     * The page request sets the page size (20 by default, 1 to 100) and the sort. The
     * maxResults criterion is not used.
     *
     * Sort keys: display_order, code, id, created_at. A missing or unknown key selects
     * display_order.
     * The direction is resolved separately: a missing or invalid direction selects
     * ascending, and a valid direction also applies when the key is replaced.
     *
     * @return PageResultDTO<CategoryDTO>
     */
    public function paginateForManagement(
        CategoryListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO;

    /**
     * Returns a management page, base total, and filtered count for root Categories.
     * Paging and sorting follow paginateForManagement().
     *
     * @return PageResultDTO<CategoryDTO>
     */
    public function paginateRootCategoriesForManagement(
        CategoryListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO;

    /**
     * Returns a management page, base total, and filtered count for direct children of the selected parent.
     * Paging and sorting follow paginateForManagement().
     *
     * @return PageResultDTO<CategoryDTO>
     */
    public function paginateChildrenForManagement(
        int $parentId,
        CategoryListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO;
}
