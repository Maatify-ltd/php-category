<?php

declare(strict_types=1);

namespace Maatify\Category\Content\Query\Management\Repository;

use Maatify\Category\Common\Enum\CategoryDeletedStateEnum;
use Maatify\Category\Content\Query\DTO\CategoryContentCollectionDTO;
use Maatify\Category\Content\Query\DTO\CategoryContentDTO;
use Maatify\Category\Content\Query\Management\Criteria\CategoryContentListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/** Dedicated management read port for Category Content. */
interface CategoryContentManagementReadQueryInterface
{
    /** Finds a Content using the requested explicit soft-deletion state. */
    public function findContentById(
        int $contentId,
        CategoryDeletedStateEnum $deletedState,
    ): ?CategoryContentDTO;

    /** Lists Contents in language-code/id order, bounded by the criteria. */
    public function listContents(
        CategoryContentListCriteriaDTO $criteria,
    ): CategoryContentCollectionDTO;

    /**
     * Returns the management page, base total, and filtered count for the requested scope.
     *
     * @return PageResultDTO<CategoryContentDTO>
     */
    public function paginateContents(CategoryContentListCriteriaDTO $criteria, PageRequest $pageRequest): PageResultDTO;
}
