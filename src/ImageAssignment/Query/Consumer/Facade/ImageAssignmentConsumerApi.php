<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Query\Consumer\Facade;

use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;
use Maatify\Category\ImageAssignment\Query\Consumer\Service\ImageAssignmentConsumerServiceInterface;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentCollectionDTO;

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
}
