<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Query\Consumer\Service;

use Maatify\Category\Category\Query\DTO\CategoryCollectionDTO;
use Maatify\Category\Category\Query\DTO\CategoryDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Application contract for the Category records that a consumer can see.
 *
 * It exposes no mutations, management reads, or status and deleted-state filters. The
 * Host remains responsible for permissions.
 *
 * An integer identity below 1 throws CategoryInvalidArgumentException. A stored value
 * that cannot be read as its column type throws CategoryPersistenceException. A readable
 * value that breaks a rule of a package DTO throws CategoryInvalidArgumentException.
 * Driver failures propagate unchanged, usually as PDOException.
 */
interface CategoryConsumerServiceInterface
{
    /**
     * Returns an active, non-deleted Category whose entire ancestor chain is visible.
     *
     * @throws \Maatify\Category\Category\Exception\CategoryNotFoundException When the Category is missing or not visible.
     * @throws \Throwable When a storage or transaction operation fails.
     */
    public function getById(int $categoryId): CategoryDTO;

    /** Returns a bounded list of visible root Categories in display-order and identity order. */
    public function listRootCategories(
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryCollectionDTO;

    /** Returns a bounded list of visible direct children of the selected parent in display-order and identity order. */
    public function listChildren(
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
    public function paginateRootCategories(PageRequest $pageRequest): PageResultDTO;

    /**
     * Returns one page of the visible direct children of the selected parent, with their total count.
     * Paging and sorting follow paginateRootCategories().
     *
     * @return PageResultDTO<CategoryDTO>
     */
    public function paginateChildren(int $parentId, PageRequest $pageRequest): PageResultDTO;
}
