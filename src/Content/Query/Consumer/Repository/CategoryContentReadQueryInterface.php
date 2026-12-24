<?php

declare(strict_types=1);

namespace Maatify\Category\Content\Query\Consumer\Repository;

use Maatify\Category\Content\Query\DTO\CategoryContentCollectionDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\Content\Query\DTO\CategoryContentDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/** Dedicated public read port for visible Category Content behavior. */
interface CategoryContentReadQueryInterface
{
    /**
     * Lists non-deleted contents for a visible Category in language-code
     * order. The Package validates the syntactic/storage contract; the Host
     * validates semantic language support and owns fallback/locale policy.
     */
    public function listVisibleContents(
        int $categoryId,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentCollectionDTO;

    /**
     * Returns one page of the visible Content of the Category, with its total count.
     *
     * Paging: a missing or invalid page selects page 1, and a page after the last one resets
     * to page 1, so stop when hasNext is false. Page size is 1 to 100 and defaults to 20.
     * Sort keys: language_code and id; the default is language_code ascending, with id as the tie-breaker.
     *
     * @return PageResultDTO<CategoryContentDTO>
     */
    public function paginateVisibleContents(int $categoryId, PageRequest $pageRequest): PageResultDTO;
}
