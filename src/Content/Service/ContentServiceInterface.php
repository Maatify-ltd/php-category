<?php

declare(strict_types=1);

namespace Maatify\Category\Content\Service;

use Maatify\Category\Common\Enum\CategoryDeletedStateEnum;
use Maatify\Category\Content\Mutation\Command\CreateCategoryContentCommand;
use Maatify\Category\Content\Mutation\Command\RestoreCategoryContentCommand;
use Maatify\Category\Content\Mutation\Command\SoftDeleteCategoryContentCommand;
use Maatify\Category\Content\Mutation\Command\UpdateCategoryContentCommand;
use Maatify\Category\Content\Mutation\Command\UpdateCategoryContentDescriptionCommand;
use Maatify\Category\Content\Mutation\Command\UpdateCategoryContentNameCommand;
use Maatify\Category\Content\Query\DTO\CategoryContentCollectionDTO;
use Maatify\Category\Content\Query\DTO\CategoryContentDTO;
use Maatify\Category\Content\Query\Management\Criteria\CategoryContentListCriteriaDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Public application contract for Content mutations, visible reads, and management
 * reads.
 *
 * An integer identity below 1 throws CategoryInvalidArgumentException.
 *
 * Stored values fail in two ways. A value that cannot be read as its column type, such
 * as a malformed timestamp, and an invalid generated identity throw
 * CategoryPersistenceException. A readable value that breaks a rule of a package
 * DTO, such as a blank name, throws CategoryInvalidArgumentException.
 *
 * Driver failures that are not classified propagate unchanged, usually as
 * PDOException.
 *
 * Mutations can also throw Persistence's TransactionExecutionException when the
 * transaction cannot be settled. After these or a driver failure, a Host that owns the
 * transaction must check it and the connection before reuse.
 */
interface ContentServiceInterface
{
    /**
     * Creates a Content row for a non-deleted Category and returns its identity.
     * A nullable language selects the exact localization slot.
     *
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When the Category is missing or deleted.
     * @throws \Maatify\Category\Content\Mutation\Exception\CategoryContentAlreadyExistsException When the Category has Content for the language, including a deleted row.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function create(CreateCategoryContentCommand $command): int;

    /**
     * Replaces the name and description of a non-deleted Content row. Its Category and language do not change.
     *
     * @throws \Maatify\Category\Content\Exception\CategoryContentNotFoundException When the Content row is missing or deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function update(UpdateCategoryContentCommand $command): void;

    /**
     * Updates the name on a non-deleted Content row, preserving its description and exact localization.
     *
     * @throws \Maatify\Category\Content\Exception\CategoryContentNotFoundException When the Content row is missing or deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function updateName(UpdateCategoryContentNameCommand $command): void;

    /**
     * Updates the description on a non-deleted Content row, preserving its name and exact localization.
     *
     * @throws \Maatify\Category\Content\Exception\CategoryContentNotFoundException When the Content row is missing or deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function updateDescription(UpdateCategoryContentDescriptionCommand $command): void;

    /**
     * Marks the Content row deleted while retaining its Category and language identity.
     *
     * @throws \Maatify\Category\Content\Exception\CategoryContentNotFoundException When the Content row is missing or already deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function softDelete(SoftDeleteCategoryContentCommand $command): void;

    /**
     * Restores the deleted Content row using its existing localization identity.
     *
     * @throws \Maatify\Category\Content\Exception\CategoryContentNotFoundException When the Content row is missing or not deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function restore(RestoreCategoryContentCommand $command): void;

    /** Returns visible Content for the Category. The package does not choose a fallback translation. */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentCollectionDTO;

    /**
     * Finds the Content row by identity under the requested deletion state, independently of consumer visibility.
     *
     * @throws \Maatify\Category\Content\Exception\CategoryContentNotFoundException When no row matches in the requested deletion state.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function getByIdForManagement(
        int $contentId,
        CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
    ): CategoryContentDTO;

    /** Lists Content row records under the supplied management criteria in deterministic order. */
    public function listForManagement(CategoryContentListCriteriaDTO $criteria): CategoryContentCollectionDTO;

    /**
     * Returns a management page, base total, and filtered count for Content row records
     * under the supplied criteria.
     *
     * The page request sets the page size (20 by default, 1 to 100) and the sort. The
     * maxResults criterion is not used.
     *
     * Sort keys: language_code, category_id, id, created_at. A missing or unknown key
     * selects language_code.
     * The direction is resolved separately: a missing or invalid direction selects
     * ascending, and a valid direction also applies when the key is replaced.
     *
     * @return PageResultDTO<CategoryContentDTO>
     */
    public function paginateForManagement(CategoryContentListCriteriaDTO $criteria, PageRequest $pageRequest): PageResultDTO;
}
