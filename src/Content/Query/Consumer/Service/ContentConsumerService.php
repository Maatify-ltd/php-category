<?php

declare(strict_types=1);

namespace Maatify\Category\Content\Query\Consumer\Service;

use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\Common\DTO\CategoryIdDTO;
use Maatify\Category\Content\Query\Consumer\Repository\CategoryContentReadQueryInterface;
use Maatify\Category\Content\Query\DTO\CategoryContentCollectionDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/** Validates identities and delegates visible Category Content reads to the read port. */
final readonly class ContentConsumerService implements ContentConsumerServiceInterface
{
    public function __construct(private CategoryContentReadQueryInterface $visibleReader) {}

    /** {@inheritDoc} */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentCollectionDTO {
        $id = (new CategoryIdDTO($categoryId, 'categoryId'))->value;

        return $this->visibleReader->listVisibleContents($id, $criteria);
    }

    /** {@inheritDoc} */
    public function paginateVisibleForCategory(int $categoryId, PageRequest $pageRequest): PageResultDTO
    {
        $id = (new CategoryIdDTO($categoryId, 'categoryId'))->value;

        return $this->visibleReader->paginateVisibleContents($id, $pageRequest);
    }
}
