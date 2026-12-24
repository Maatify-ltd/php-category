<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Query\Consumer\Facade;

use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentCollectionDTO;

/**
 * Read-only API for the Category Image Assignment records that a consumer can see.
 *
 * It exposes no mutations, management reads, or status and deleted-state filters. The
 * Host remains responsible for permissions.
 *
 * An integer identity below 1 throws CategoryInvalidArgumentException. A stored value
 * that cannot be read as its column type throws CategoryPersistenceException. A readable
 * value that breaks a rule of a package DTO throws CategoryInvalidArgumentException.
 * Driver failures propagate unchanged, usually as PDOException.
 */
interface ImageAssignmentConsumerApiInterface
{
    /**
     * Returns visible assignments in the exact language, platform, and Role scope, ordered
     * by display order and identity. A null dimension, including the Role, matches only
     * assignments without that value. Assignments of an inactive or deleted Role are not
     * visible.
     */
    public function listVisibleForCategory(
        int $categoryId,
        CategoryImageAssignmentScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryImageAssignmentCollectionDTO;
}
