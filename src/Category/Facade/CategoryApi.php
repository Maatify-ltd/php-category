<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Facade;

use Maatify\Category\Category\Service\CategoryService;
use Maatify\Category\Common\Enum\CategoryDeletedStateEnum;
use Maatify\Category\Category\Service\CategoryServiceInterface;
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

/** Public Category domain API; all orchestration remains in CategoryService. */
final readonly class CategoryApi implements CategoryApiInterface
{
    public function __construct(private CategoryServiceInterface $service) {}

    /** {@inheritDoc} */
    public function create(CreateCategoryCommand $command): int
    {
        return $this->service->create($command);
    }

    /** {@inheritDoc} */
    public function move(MoveCategoryCommand $command): void
    {
        $this->service->move($command);
    }

    /** {@inheritDoc} */
    public function softDelete(SoftDeleteCategoryCommand $command): void
    {
        $this->service->softDelete($command);
    }

    /** {@inheritDoc} */
    public function restore(RestoreCategoryCommand $command): void
    {
        $this->service->restore($command);
    }

    /** {@inheritDoc} */
    public function updateStatus(UpdateCategoryStatusCommand $command): void
    {
        $this->service->updateStatus($command);
    }

    /** {@inheritDoc} */
    public function updateDisplayOrder(UpdateCategoryDisplayOrderCommand $command): void
    {
        $this->service->updateDisplayOrder($command);
    }

    /** {@inheritDoc} */
    public function getById(int $categoryId): CategoryDTO
    {
        return $this->service->getById($categoryId);
    }

    /** {@inheritDoc} */
    public function listRootCategories(
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryCollectionDTO {
        return $this->service->listRootCategories($criteria);
    }

    /** {@inheritDoc} */
    public function listChildren(
        int $parentId,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryCollectionDTO {
        return $this->service->listChildren($parentId, $criteria);
    }

    /** {@inheritDoc} */
    public function getByIdForManagement(
        int $categoryId,
        CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
    ): CategoryDTO {
        return $this->service->getByIdForManagement($categoryId, $deletedState);
    }

    /** {@inheritDoc} */
    public function getByCode(
        string $code,
        CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
    ): CategoryDTO {
        return $this->service->getByCode($code, $deletedState);
    }

    /** {@inheritDoc} */
    public function listForManagement(CategoryListCriteriaDTO $criteria): CategoryCollectionDTO
    {
        return $this->service->listForManagement($criteria);
    }

    /** {@inheritDoc} */
    public function listRootCategoriesForManagement(CategoryListCriteriaDTO $criteria): CategoryCollectionDTO
    {
        return $this->service->listRootCategoriesForManagement($criteria);
    }

    /** {@inheritDoc} */
    public function listChildrenForManagement(int $parentId, CategoryListCriteriaDTO $criteria): CategoryCollectionDTO
    {
        return $this->service->listChildrenForManagement($parentId, $criteria);
    }

    /** {@inheritDoc} */
    public function paginateForManagement(CategoryListCriteriaDTO $criteria, PageRequest $pageRequest): PageResultDTO
    {
        return $this->service->paginateForManagement($criteria, $pageRequest);
    }

    /** {@inheritDoc} */
    public function paginateRootCategoriesForManagement(
        CategoryListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO {
        return $this->service->paginateRootCategoriesForManagement($criteria, $pageRequest);
    }

    /** {@inheritDoc} */
    public function paginateChildrenForManagement(
        int $parentId,
        CategoryListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO {
        return $this->service->paginateChildrenForManagement($parentId, $criteria, $pageRequest);
    }
}
