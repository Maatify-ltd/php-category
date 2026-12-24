<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Query\Consumer\Service;

use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\Common\DTO\CategoryIdDTO;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;
use Maatify\Category\ImageAssignment\Query\Consumer\Repository\CategoryImageAssignmentReadQueryInterface;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentCollectionDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/** Validates identities and delegates visible Category Image Assignment reads to the read port. */
final readonly class ImageAssignmentConsumerService implements ImageAssignmentConsumerServiceInterface
{
    public function __construct(private CategoryImageAssignmentReadQueryInterface $visibleReader) {}

    /** {@inheritDoc} */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryImageAssignmentScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryImageAssignmentCollectionDTO {
        $id = (new CategoryIdDTO($categoryId, 'categoryId'))->value;

        return $this->visibleReader->listVisibleImageAssignments($id, $scope, $criteria);
    }

    /** {@inheritDoc} */
    public function paginateVisibleForCategory(
        int $categoryId,
        CategoryImageAssignmentScopeDTO $scope,
        PageRequest $pageRequest,
    ): PageResultDTO {
        $id = (new CategoryIdDTO($categoryId, 'categoryId'))->value;

        return $this->visibleReader->paginateVisibleImageAssignments($id, $scope, $pageRequest);
    }
}
