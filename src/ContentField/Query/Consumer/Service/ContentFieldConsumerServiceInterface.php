<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Query\Consumer\Service;

use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldCollectionDTO;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Application contract for the Category Content Field records that a consumer can see.
 *
 * It exposes no mutations, management reads, or status and deleted-state filters. The
 * Host remains responsible for permissions.
 *
 * An integer identity below 1 throws CategoryInvalidArgumentException. A stored value
 * that cannot be read as its column type throws CategoryPersistenceException. A readable
 * value that breaks a rule of a package DTO throws CategoryInvalidArgumentException.
 * Driver failures propagate unchanged, usually as PDOException.
 */
interface ContentFieldConsumerServiceInterface
{
    /** Returns visible fields in the exact nullable language and platform scope, ordered by display order and identity. */
    public function listVisibleForCategory(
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
    public function paginateVisibleForCategory(
        int $categoryId,
        CategoryContentFieldScopeDTO $scope,
        PageRequest $pageRequest,
    ): PageResultDTO;
}
