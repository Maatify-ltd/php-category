<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Query\Consumer\Repository;

use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldCollectionDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/** Dedicated public read port for visible Content Field behavior. */
interface CategoryContentFieldReadQueryInterface
{
    /** Lists fields for the exact requested scope, with no fallback. */
    public function listVisibleContentFields(
        int $categoryId,
        CategoryContentFieldScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentFieldCollectionDTO;

    /**
     * Returns one page of the visible fields in the exact scope, with their total count.
     *
     * Paging: a missing or invalid page selects page 1, and a page after the last one resets
     * to page 1, so stop when hasNext is false. Page size is 1 to 100 and defaults to 20.
     * Sort keys: display_order and id; the default is display_order ascending, with id as the tie-breaker.
     *
     * @return PageResultDTO<CategoryContentFieldDTO>
     */
    public function paginateVisibleContentFields(
        int $categoryId,
        CategoryContentFieldScopeDTO $scope,
        PageRequest $pageRequest,
    ): PageResultDTO;
}
