<?php

declare(strict_types=1);

namespace Maatify\Category\ImageRole\Service;

use Maatify\Category\Common\Enum\CategoryDeletedStateEnum;
use Maatify\Category\ImageRole\Query\DTO\CategoryImageRoleDTO;
use Maatify\Category\ImageRole\Lifecycle\Command\CreateCategoryImageRoleCommand;
use Maatify\Category\ImageRole\Lifecycle\Command\RestoreCategoryImageRoleCommand;
use Maatify\Category\ImageRole\Lifecycle\Command\SoftDeleteCategoryImageRoleCommand;
use Maatify\Category\ImageRole\Lifecycle\Command\UpdateCategoryImageRoleStatusCommand;
use Maatify\Category\ImageRole\Query\DTO\CategoryImageRoleCollectionDTO;
use Maatify\Category\ImageRole\Query\Criteria\CategoryImageRoleListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Public application contract for Image Role mutations and management reads.
 *
 * An integer identity below 1 throws CategoryInvalidArgumentException.
 *
 * Stored values fail in two ways. A value that cannot be read as its column type, such
 * as an unknown status, and an invalid generated identity throw
 * CategoryPersistenceException. A readable value that breaks a rule of a package
 * DTO, such as a blank key, throws CategoryInvalidArgumentException.
 *
 * Driver failures that are not classified propagate unchanged, usually as
 * PDOException.
 *
 * Mutations can also throw Persistence's TransactionExecutionException when the
 * transaction cannot be settled. After these or a driver failure, a Host that owns the
 * transaction must check it and the connection before reuse.
 */
interface ImageRoleServiceInterface
{
    /**
     * Registers a Role with a globally unique key and returns its identity.
     * Deleted Roles continue to reserve their keys.
     *
     * @throws \Maatify\Category\ImageRole\Lifecycle\Exception\CategoryImageRoleAlreadyExistsException When any Role, including a deleted one, has the key.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function create(CreateCategoryImageRoleCommand $command): int;

    /**
     * Sets the status of a non-deleted Role independently of soft deletion.
     *
     * @throws \Maatify\Category\ImageRole\Exception\CategoryImageRoleNotFoundException When the Role is missing or deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function updateStatus(UpdateCategoryImageRoleStatusCommand $command): void;

    /**
     * Marks the Role deleted while keeping its key reserved.
     *
     * @throws \Maatify\Category\ImageRole\Exception\CategoryImageRoleNotFoundException When the Role is missing or already deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function softDelete(SoftDeleteCategoryImageRoleCommand $command): void;

    /**
     * Restores a deleted Role with its existing identity and status.
     *
     * @throws \Maatify\Category\ImageRole\Exception\CategoryImageRoleNotFoundException When the Role is missing or not deleted.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function restore(RestoreCategoryImageRoleCommand $command): void;

    /**
     * Finds the Image Role by identity under the requested deletion state, independently of consumer visibility.
     *
     * @throws \Maatify\Category\ImageRole\Exception\CategoryImageRoleNotFoundException When no row matches in the requested deletion state.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function getByIdForManagement(
        int $roleId,
        CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
    ): CategoryImageRoleDTO;

    /**
     * Finds a Role by its exact key and the requested deletion state, independently of consumer visibility.
     *
     * @throws \Maatify\Category\Common\Exception\CategoryInvalidArgumentException When the key is blank or longer than 100 characters.
     * @throws \Maatify\Category\ImageRole\Exception\CategoryImageRoleNotFoundException When no row matches in the requested deletion state.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function getByKeyForManagement(
        string $roleKey,
        CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
    ): CategoryImageRoleDTO;

    /** Lists Image Role records under the supplied management criteria in deterministic order. */
    public function listForManagement(CategoryImageRoleListCriteriaDTO $criteria): CategoryImageRoleCollectionDTO;

    /**
     * Returns a management page, base total, and filtered count for Image Role records
     * under the supplied criteria.
     *
     * The page request sets the page size (20 by default, 1 to 100) and the sort. The
     * maxResults criterion is not used.
     *
     * Sort keys: role_key, status, id, created_at. A missing or unknown key selects
     * role_key.
     * The direction is resolved separately: a missing or invalid direction selects
     * ascending, and a valid direction also applies when the key is replaced.
     *
     * @return PageResultDTO<CategoryImageRoleDTO>
     */
    public function paginateForManagement(CategoryImageRoleListCriteriaDTO $criteria, PageRequest $pageRequest): PageResultDTO;
}
