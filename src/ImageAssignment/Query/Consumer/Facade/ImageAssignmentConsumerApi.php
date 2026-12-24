<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Query\Consumer\Facade;

use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;
use Maatify\Category\ImageAssignment\Query\Consumer\Service\ImageAssignmentConsumerServiceInterface;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentCollectionDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/** Read-only Category Image Assignment API; ImageAssignmentConsumerService applies the read rules. */
final readonly class ImageAssignmentConsumerApi implements ImageAssignmentConsumerApiInterface
{
    public function __construct(private ImageAssignmentConsumerServiceInterface $service) {}

    /** {@inheritDoc} */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryImageAssignmentScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryImageAssignmentCollectionDTO {
        return $this->service->listVisibleForCategory($categoryId, $scope, $criteria);
    }

    /** {@inheritDoc} */
    public function paginateVisibleForCategory(
        int $categoryId,
        CategoryImageAssignmentScopeDTO $scope,
        PageRequest $pageRequest,
    ): PageResultDTO {
        return $this->service->paginateVisibleForCategory($categoryId, $scope, $pageRequest);
    }
}
