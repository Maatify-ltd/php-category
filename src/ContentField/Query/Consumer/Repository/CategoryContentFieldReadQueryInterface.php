<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Query\Consumer\Repository;

use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldCollectionDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;

/** Dedicated public read port for visible Content Field behavior. */
interface CategoryContentFieldReadQueryInterface
{
    /** Lists fields for the exact requested scope, with no fallback. */
    public function listVisibleContentFields(
        int $categoryId,
        CategoryContentFieldScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentFieldCollectionDTO;
}
