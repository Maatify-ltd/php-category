<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Query\Consumer\Facade;

use Maatify\Category\Category\Query\Consumer\Service\CategoryConsumerServiceInterface;
use Maatify\Category\Category\Query\DTO\CategoryCollectionDTO;
use Maatify\Category\Category\Query\DTO\CategoryDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/** Read-only Category API; CategoryConsumerService applies the read rules. */
final readonly class CategoryConsumerApi implements CategoryConsumerApiInterface
{
    public function __construct(private CategoryConsumerServiceInterface $service) {}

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
    public function paginateRootCategories(PageRequest $pageRequest): PageResultDTO
    {
        return $this->service->paginateRootCategories($pageRequest);
    }

    /** {@inheritDoc} */
    public function paginateChildren(int $parentId, PageRequest $pageRequest): PageResultDTO
    {
        return $this->service->paginateChildren($parentId, $pageRequest);
    }
}
