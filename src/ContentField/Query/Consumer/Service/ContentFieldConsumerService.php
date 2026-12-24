<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Query\Consumer\Service;

use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\Common\DTO\CategoryIdDTO;
use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;
use Maatify\Category\ContentField\Query\Consumer\Repository\CategoryContentFieldReadQueryInterface;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldCollectionDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/** Validates identities and delegates visible Category Content Field reads to the read port. */
final readonly class ContentFieldConsumerService implements ContentFieldConsumerServiceInterface
{
    public function __construct(private CategoryContentFieldReadQueryInterface $visibleReader) {}

    /** {@inheritDoc} */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryContentFieldScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentFieldCollectionDTO {
        $id = (new CategoryIdDTO($categoryId, 'categoryId'))->value;

        return $this->visibleReader->listVisibleContentFields($id, $scope, $criteria);
    }

    /** {@inheritDoc} */
    public function paginateVisibleForCategory(
        int $categoryId,
        CategoryContentFieldScopeDTO $scope,
        PageRequest $pageRequest,
    ): PageResultDTO {
        $id = (new CategoryIdDTO($categoryId, 'categoryId'))->value;

        return $this->visibleReader->paginateVisibleContentFields($id, $scope, $pageRequest);
    }
}
