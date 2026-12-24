<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Query\Management\Criteria;

use Maatify\Category\Common\Enum\CategoryDeletedStateEnum;
use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;

/** Bounded management criteria for Image Assignment reads. */
final readonly class CategoryImageAssignmentListCriteriaDTO implements \JsonSerializable
{
    public const DEFAULT_MAX_RESULTS = 100;
    public const MAX_MAX_RESULTS = 100;

    public CategoryImageAssignmentRoleFilterDTO $roleFilter;

    /**
     * A null Category or scope adds no filter. In a supplied scope, a null language or platform matches
     * only null.
     *
     * A null roleFilter derives Role matching from the scope: no scope matches every Role,
     * a scope without a Role matches only assignments without a Role, and a scope with a
     * Role matches that Role.
     *
     * A supplied roleFilter replaces the Role of the scope: omitted() matches every Role,
     * exactNull() matches only assignments without a Role, and forRole() matches one Role.
     *
     * maxResults (1 to 100) bounds list reads only; paginated reads use the page request.
     */
    public function __construct(
        public ?int $categoryId = null,
        public ?CategoryImageAssignmentScopeDTO $scope = null,
        public CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
        public int $maxResults = self::DEFAULT_MAX_RESULTS,
        ?CategoryImageAssignmentRoleFilterDTO $roleFilter = null,
    ) {
        if ($categoryId !== null && $categoryId < 1) {
            throw CategoryInvalidArgumentException::nonPositiveId('categoryId');
        }

        if ($maxResults < 1 || $maxResults > self::MAX_MAX_RESULTS) {
            throw CategoryInvalidArgumentException::invalidListLimit($maxResults, self::MAX_MAX_RESULTS);
        }

        $this->roleFilter = $roleFilter
            ?? ($scope === null
                ? CategoryImageAssignmentRoleFilterDTO::omitted()
                : ($scope->roleId === null
                    ? CategoryImageAssignmentRoleFilterDTO::exactNull()
                    : CategoryImageAssignmentRoleFilterDTO::forRole($scope->roleId)));
    }

    /** @return array{categoryId: ?int, scope: ?array{languageCode: ?string, platform: ?string, roleId: ?int}, deletedState: string, maxResults: int, roleFilter: array{mode: string, roleId: ?int}} */
    public function jsonSerialize(): mixed
    {
        return [
            'categoryId' => $this->categoryId,
            'scope' => $this->scope?->jsonSerialize(),
            'deletedState' => $this->deletedState->value,
            'maxResults' => $this->maxResults,
            'roleFilter' => $this->roleFilter->jsonSerialize(),
        ];
    }
}
