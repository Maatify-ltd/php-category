<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Query\Consumer\Service;

use Maatify\Category\Category\Exception\CategoryNotFoundException;
use Maatify\Category\Category\Query\Consumer\Repository\CategoryReadQueryInterface;
use Maatify\Category\Category\Query\DTO\CategoryCollectionDTO;
use Maatify\Category\Category\Query\DTO\CategoryDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\Common\DTO\CategoryIdDTO;

/** Validates identities and delegates visible Category reads to the read port. */
final readonly class CategoryConsumerService implements CategoryConsumerServiceInterface
{
    public function __construct(private CategoryReadQueryInterface $visibleReader) {}

    /** {@inheritDoc} */
    public function getById(int $categoryId): CategoryDTO
    {
        $id = (new CategoryIdDTO($categoryId, 'categoryId'))->value;
        $category = $this->visibleReader->findVisibleById($id);

        if ($category === null) {
            throw CategoryNotFoundException::withId($id);
        }

        return $category;
    }

    /** {@inheritDoc} */
    public function listRootCategories(
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryCollectionDTO {
        return $this->visibleReader->listVisibleRootCategories($criteria);
    }

    /** {@inheritDoc} */
    public function listChildren(
        int $parentId,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryCollectionDTO {
        $id = (new CategoryIdDTO($parentId, 'parentId'))->value;

        return $this->visibleReader->listVisibleChildren($id, $criteria);
    }
}
