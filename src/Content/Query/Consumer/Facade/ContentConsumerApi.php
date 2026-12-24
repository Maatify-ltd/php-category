<?php

declare(strict_types=1);

namespace Maatify\Category\Content\Query\Consumer\Facade;

use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\Content\Query\Consumer\Service\ContentConsumerServiceInterface;
use Maatify\Category\Content\Query\DTO\CategoryContentCollectionDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/** Read-only Category Content API; ContentConsumerService applies the read rules. */
final readonly class ContentConsumerApi implements ContentConsumerApiInterface
{
    public function __construct(private ContentConsumerServiceInterface $service) {}

    /** {@inheritDoc} */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentCollectionDTO {
        return $this->service->listVisibleForCategory($categoryId, $criteria);
    }

    /** {@inheritDoc} */
    public function paginateVisibleForCategory(int $categoryId, PageRequest $pageRequest): PageResultDTO
    {
        return $this->service->paginateVisibleForCategory($categoryId, $pageRequest);
    }
}
