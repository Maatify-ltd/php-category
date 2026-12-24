<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Query\Consumer\Repository;

use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentCollectionDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/** Dedicated public read port for visible Image Assignment behavior. */
interface CategoryImageAssignmentReadQueryInterface
{
    /** Lists assignments for the exact requested scope, with no fallback. */
    public function listVisibleImageAssignments(
        int $categoryId,
        CategoryImageAssignmentScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryImageAssignmentCollectionDTO;

    /**
     * Returns one page of the visible assignments in the exact scope, with their total count.
     *
     * Paging: a missing or invalid page selects page 1, and a page after the last one resets
     * to page 1, so stop when hasNext is false. Page size is 1 to 100 and defaults to 20.
     * Sort keys: display_order and id; the default is display_order ascending, with id as the tie-breaker.
     *
     * @return PageResultDTO<CategoryImageAssignmentDTO>
     */
    public function paginateVisibleImageAssignments(
        int $categoryId,
        CategoryImageAssignmentScopeDTO $scope,
        PageRequest $pageRequest,
    ): PageResultDTO;
}
