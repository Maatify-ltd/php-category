<?php

declare(strict_types=1);

namespace Maatify\Category\Content\Query\Consumer\Service;

use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\Content\Query\DTO\CategoryContentCollectionDTO;

/**
 * Application contract for the Category Content records that a consumer can see.
 *
 * It exposes no mutations, management reads, or status and deleted-state filters. The
 * Host remains responsible for permissions.
 *
 * An integer identity below 1 throws CategoryInvalidArgumentException. A stored value
 * that cannot be read as its column type throws CategoryPersistenceException. A readable
 * value that breaks a rule of a package DTO throws CategoryInvalidArgumentException.
 * Driver failures propagate unchanged, usually as PDOException.
 */
interface ContentConsumerServiceInterface
{
    /** Returns visible Content for the Category. The package does not choose a fallback translation. */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentCollectionDTO;
}
