<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Service;

use Maatify\Category\Common\Enum\CategoryDeletedStateEnum;
use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;
use Maatify\Category\ContentField\Mutation\Command\CreateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\RestoreCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\SoftDeleteCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\UpdateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\UpdateCategoryContentFieldValueCommand;
use Maatify\Category\ContentField\Ordering\Command\UpdateCategoryContentFieldDisplayOrderCommand;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldCollectionDTO;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldDTO;
use Maatify\Category\ContentField\Query\Management\Criteria\CategoryContentFieldListCriteriaDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Public application contract for Content Field mutations, visible reads, and
 * management reads.
 *
 * An integer identity below 1 throws CategoryInvalidArgumentException.
 *
 * Stored values fail in two ways. A value that cannot be read as its column type, such
 * as an unknown format, and an invalid generated identity throw
 * CategoryPersistenceException. A readable value that breaks a rule of a package
 * DTO, such as a JSON field whose value is not valid JSON, throws
 * CategoryInvalidArgumentException.
 *
 * Driver failures that are not classified propagate unchanged, usually as
 * PDOException.
 *
 * Mutations can also throw Persistence's TransactionExecutionException when the
 * transaction cannot be settled, and its OrderingExecutionException when a position
 * cannot be allocated or written. After these or a driver failure, a Host that owns
 * the transaction must check it and the connection before reuse.
 */
interface ContentFieldServiceInterface
{
    /**
     * Creates a Content Field in its exact Category, key, language, and platform scope and returns its identity.
     *
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When the Category is missing or deleted.
     * @throws \Maatify\Category\ContentField\Mutation\Exception\CategoryContentFieldAlreadyExistsException When the scope has the key, including on a deleted field.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function create(CreateCategoryContentFieldCommand $command): int;

    /**
     * Replaces the format and value of a non-deleted Content Field. Its scope and key do not change.
     *
     * @throws \Maatify\Category\ContentField\Exception\CategoryContentFieldNotFoundException When the field is missing or deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function update(UpdateCategoryContentFieldCommand $command): void;

    /**
     * Updates a non-deleted field value with validation against the stored format.
     *
     * @throws \Maatify\Category\ContentField\Exception\CategoryContentFieldNotFoundException When the field is missing or deleted.
     * @throws \Maatify\Category\Common\Exception\CategoryInvalidArgumentException When the stored format is JSON and the value is not valid JSON.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function updateValue(UpdateCategoryContentFieldValueCommand $command): void;

    /**
     * Moves a non-deleted field to a one-based position within its exact Category,
     * language, and platform scope. A position after the last field selects the last
     * position.
     *
     * @throws \Maatify\Category\ContentField\Exception\CategoryContentFieldNotFoundException When the field is missing or deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function updateDisplayOrder(UpdateCategoryContentFieldDisplayOrderCommand $command): void;

    /**
     * Marks a field deleted while keeping its stable key and scope reserved.
     *
     * @throws \Maatify\Category\ContentField\Exception\CategoryContentFieldNotFoundException When the field is missing or already deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function softDelete(SoftDeleteCategoryContentFieldCommand $command): void;

    /**
     * Restores the deleted field using its existing identity.
     * It returns to its stored position, or to the end of its scope when a
     * non-deleted row holds that position.
     *
     * @throws \Maatify\Category\ContentField\Exception\CategoryContentFieldNotFoundException When the field is missing or not deleted.
     * @throws \Maatify\Category\Common\Exception\CategoryInvalidArgumentException When the lookup connection supplied to CategoryFactory::forHost() is not valid.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function restore(RestoreCategoryContentFieldCommand $command): void;

    /** Returns visible fields in the exact nullable language and platform scope, ordered by display order and identity. */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryContentFieldScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentFieldCollectionDTO;

    /**
     * Finds the Content Field by identity under the requested deletion state, independently of consumer visibility.
     *
     * @throws \Maatify\Category\ContentField\Exception\CategoryContentFieldNotFoundException When no row matches in the requested deletion state.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function getByIdForManagement(
        int $fieldId,
        CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
    ): CategoryContentFieldDTO;

    /** Lists Content Field records under the supplied management criteria in deterministic order. */
    public function listForManagement(CategoryContentFieldListCriteriaDTO $criteria): CategoryContentFieldCollectionDTO;

    /**
     * Returns a management page, base total, and filtered count for Content Field records
     * under the supplied criteria.
     *
     * The page request sets the page size (20 by default, 1 to 100) and the sort. The
     * maxResults criterion is not used.
     *
     * Sort keys: business_order, category_id, field_key, display_order, id, created_at. A
     * missing or unknown key selects business_order, the order of listForManagement().
     * The direction is resolved separately: a missing or invalid direction selects
     * ascending, and a valid direction also applies when the key is replaced.
     *
     * @return PageResultDTO<CategoryContentFieldDTO>
     */
    public function paginateForManagement(
        CategoryContentFieldListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO;
}
