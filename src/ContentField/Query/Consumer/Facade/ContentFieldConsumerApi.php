<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Query\Consumer\Facade;

use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;
use Maatify\Category\ContentField\Query\Consumer\Service\ContentFieldConsumerServiceInterface;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldCollectionDTO;

/** Read-only Category Content Field API; ContentFieldConsumerService applies the read rules. */
final readonly class ContentFieldConsumerApi implements ContentFieldConsumerApiInterface
{
    public function __construct(private ContentFieldConsumerServiceInterface $service) {}

    /** {@inheritDoc} */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryContentFieldScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentFieldCollectionDTO {
        return $this->service->listVisibleForCategory($categoryId, $scope, $criteria);
    }
}
