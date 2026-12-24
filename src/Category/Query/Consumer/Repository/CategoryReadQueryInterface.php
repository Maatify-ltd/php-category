<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Query\Consumer\Repository;

use Maatify\Category\Category\Query\DTO\CategoryCollectionDTO;
use Maatify\Category\Category\Query\DTO\CategoryDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/** Dedicated public read port for visible Category query behavior. */
interface CategoryReadQueryInterface
{
    /** Finds a non-deleted, active Category whose complete ancestor chain is visible. */
    public function findVisibleById(int $categoryId): ?CategoryDTO;

    /** Lists visible root Categories in deterministic display order. */
    public function listVisibleRootCategories(
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryCollectionDTO;

    /**
     * Lists visible direct children of an active parent whose complete ancestor
     * chain is visible.
     */
    public function listVisibleChildren(
        int $parentId,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryCollectionDTO;

    /**
     * Returns one page of the visible root Categories, with their total count.
     *
     * Paging: a missing or invalid page selects page 1, and a page after the last one resets
     * to page 1, so stop when hasNext is false. Page size is 1 to 100 and defaults to 20.
     * Sort keys: display_order and id; the default is display_order ascending, with id as the tie-breaker.
     *
     * @return PageResultDTO<CategoryDTO>
     */
    public function paginateVisibleRootCategories(PageRequest $pageRequest): PageResultDTO;

    /**
     * Returns one page of the visible direct children of the selected parent, with their total count.
     * Paging and sorting follow paginateVisibleRootCategories().
     *
     * @return PageResultDTO<CategoryDTO>
     */
    public function paginateVisibleChildren(int $parentId, PageRequest $pageRequest): PageResultDTO;
}
