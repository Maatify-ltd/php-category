<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Query\Consumer\Service;

use Maatify\Category\Category\Query\DTO\CategoryCollectionDTO;
use Maatify\Category\Category\Query\DTO\CategoryDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;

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
}
